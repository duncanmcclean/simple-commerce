<?php

namespace DuncanMcClean\SimpleCommerce\Gateways\Builtin;

use DuncanMcClean\SimpleCommerce\Contracts\Gateway;
use DuncanMcClean\SimpleCommerce\Contracts\Order;
use DuncanMcClean\SimpleCommerce\Currency;
use DuncanMcClean\SimpleCommerce\Exceptions\CustomerNotFound;
use DuncanMcClean\SimpleCommerce\Exceptions\GatewayCheckoutFailed;
use DuncanMcClean\SimpleCommerce\Exceptions\PayPalDetailsMissingOnOrderException;
use DuncanMcClean\SimpleCommerce\Exceptions\RefundFailed;
use DuncanMcClean\SimpleCommerce\Facades\Customer;
use DuncanMcClean\SimpleCommerce\Facades\Order as OrderFacade;
use DuncanMcClean\SimpleCommerce\Gateways\BaseGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use PayPalCheckoutSdk\Core\PayPalHttpClient;
use PayPalCheckoutSdk\Core\ProductionEnvironment;
use PayPalCheckoutSdk\Core\SandboxEnvironment;
use PayPalCheckoutSdk\Orders\OrdersCaptureRequest;
use PayPalCheckoutSdk\Orders\OrdersCreateRequest;
use PayPalCheckoutSdk\Orders\OrdersGetRequest;
use PayPalCheckoutSdk\Payments\CapturesRefundRequest;
use Statamic\Facades\Site;

class PayPalGateway extends BaseGateway implements Gateway
{
    protected $paypalClient;

    protected static $handle = 'paypal';

    public function name(): string
    {
        return __('PayPal');
    }

    public function isOffsiteGateway(): bool
    {
        return $this->config()->get('mode', 'offsite') === 'offsite';
    }

    public function prepare(Request $request, Order $order): array
    {
        $this->setupPayPal();

        $request = new OrdersCreateRequest;
        $request->prefer('return=representation');
        $request->body = [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                [
                    'amount' => [
                        'value' => (string) substr_replace($order->grandTotal(), '.', -2, 0),
                        'currency_code' => Currency::get(Site::current())['code'],
                    ],
                    'description' => __('Order :orderNumber', ['orderNumber' => $order->orderNumber()]),
                    'custom_id' => $order->id(),
                ],
            ],
            'application_context' => [
                'cancel_url' => $this->callbackUrl([
                    '_order_id' => $order->id(),
                ]),
                'return_url' => $this->callbackUrl([
                    '_order_id' => $order->id(),
                ]),
            ],
        ];

        /** @var \PayPalHttp\HttpResponse $response */
        $response = $this->paypalClient->execute($request);

        $checkoutUrl = collect($response->result->links)
            ->where('rel', 'approve')
            ->first();

        return [
            'result' => [
                'id' => $response->result->id,
                'currency_code' => $response->result->purchase_units[0]->amount->currency_code,
            ],
            'checkout_url' => $this->isOffsiteGateway()
                ? $checkoutUrl->href
                : null,
        ];
    }

    public function checkout(Request $request, Order $order): array
    {
        if ($this->isOffsiteGateway()) {
            throw new \Exception('The PayPal gateway does not support the [checkout] method when in off-site mode.');
        }

        $this->setupPayPal();

        $request = new OrdersGetRequest($data->request()->payment_id);

        /** @var \PayPalHttp\HttpResponse $response */
        $response = $this->paypalClient->execute($request);

        if ($response->result->status !== 'APPROVED') {
            throw new GatewayCheckoutFailed(
                'The payment was not approved by PayPal. Please try again.',
            );
        }

        return json_decode(json_encode($response->result), true);
    }

    public function checkoutRules(): array
    {
        if ($this->isOffsiteGateway()) {
            return [];
        }

        return [
            'payment_id' => ['required', 'string'],
        ];
    }

    public function refund(Order $order): array
    {
        $this->setupPayPal();

        $captureId = data_get($order->gatewayData()?->data(), 'purchase_units.0.payments.captures.0.id');

        if (! $captureId) {
            throw new RefundFailed('PayPal: No capture ID was provided to action a refund.');
        }

        $request = new CapturesRefundRequest($captureId);
        $request->payPalRequestId('sc-refund-'.substr(hash('sha256', $captureId), 0, 28));
        $request->prefer('return=representation');

        /** @var \PayPalHttp\HttpResponse $response */
        $response = $this->paypalClient->execute($request);

        return json_decode(json_encode($response->result), true);
    }

    public function callback(Request $request): bool
    {
        $this->setupPayPal();

        $order = OrderFacade::find($request->get('_order_id'));

        if (! $order) {
            return false;
        }

        $paypalOrderId = isset($order->get('paypal')['result']['id'])
            ? $order->get('paypal')['result']['id']
            : null;

        if (! $paypalOrderId) {
            throw new PayPalDetailsMissingOnOrderException("Order [{$order->id()}] does not have a PayPal Order ID.");
        }

        $request = new OrdersGetRequest($paypalOrderId);

        /** @var \PayPalHttp\HttpResponse $response */
        $response = $this->paypalClient->execute($request);

        return $response->result->status === 'APPROVED';
    }

    public function webhook(Request $request)
    {
        $this->setupPayPal();

        $payload = json_decode($request->getContent(), true);

        if ($payload['event_type'] === 'CHECKOUT.ORDER.APPROVED') {
            $request = new OrdersCaptureRequest($payload['resource']['id']);
            $request->payPalRequestId('sc-capture-'.substr(hash('sha256', $payload['resource']['id']), 0, 27));
            $request->prefer('return=representation');

            /** @var \PayPalHttp\HttpResponse $response */
            $response = $this->paypalClient->execute($request);
            $responseBody = json_decode(json_encode($response->result), true);

            if ($responseBody['status'] !== 'COMPLETED') {
                return new HttpResponse;
            }

            $order = OrderFacade::find($responseBody['purchase_units'][0]['custom_id']);

            if (! $order || ! $this->captureMatchesOrder($order, $responseBody['purchase_units'][0]['payments']['captures'][0])) {
                return new HttpResponse;
            }

            $this->completePayment($order, payment: $responseBody);
        }

        return new HttpResponse;
    }

    protected function updateOrderFromPayment(Order $order, array $payment): bool
    {
        if (! $this->captureMatchesOrder($order, $payment['purchase_units'][0]['payments']['captures'][0])) {
            return false;
        }

        if (is_null($order->customer()) && $payment['payer']['name'] && $payment['payer']['email_address']) {
            try {
                $customer = Customer::findByEmail($payment['payer']['email_address']);
            } catch (CustomerNotFound $e) {
                $customer = Customer::make()
                    ->email($payment['payer']['email_address'])
                    ->data([
                        'name' => $payment['payer']['name']['given_name'].' '.$payment['payer']['name']['surname'],
                    ]);

                $customer->save();
            }

            $order->customer($customer->id());
        }

        if (! $order->shippingAddress() && isset($payment['purchase_units'][0]['shipping']['address'])) {
            $paypalShipping = $payment['purchase_units'][0]['shipping'];

            $order
                ->set('shipping_name', $paypalShipping['name']['full_name'])
                ->set('shipping_address', $paypalShipping['address']['address_line_1'])
                ->set('shipping_city', $paypalShipping['address']['admin_area_2'])
                ->set('shipping_region', $paypalShipping['address']['admin_area_1'])
                ->set('shipping_country', $paypalShipping['address']['country_code'])
                ->set('shipping_postal_code', $paypalShipping['address']['postal_code']);
        }

        return parent::updateOrderFromPayment($order, $payment);
    }

    private function captureMatchesOrder(Order $order, array $capture): bool
    {
        return $capture['status'] === 'COMPLETED'
            && (int) round($capture['amount']['value'] * 100) === (int) $order->grandTotal()
            && $capture['amount']['currency_code'] === Currency::get($order->site())['code'];
    }

    public function fieldtypeDisplay($value): array
    {
        if (! isset($value['data']['result']['id'])) {
            return ['text' => 'Unknown', 'url' => null];
        }

        $payment = $value['data']['result']['id'];

        return [
            'text' => $payment,
            'url' => null,
        ];
    }

    protected function setupPayPal()
    {
        if ($this->config()->get('environment') === 'sandbox') {
            $environment = new SandboxEnvironment(
                $this->config()->get('client_id'),
                $this->config()->get('client_secret')
            );
        } else {
            $environment = new ProductionEnvironment(
                $this->config()->get('client_id'),
                $this->config()->get('client_secret')
            );
        }

        $this->paypalClient = new PayPalHttpClient($environment);
    }
}
