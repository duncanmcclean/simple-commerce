# Changelog

## v8.2.3 (2027-01-02)

### What's fixed
- Register coupon and tax classes as serializable [#1328](https://github.com/duncanmcclean/simple-commerce/issues/1328) by @duncanmcclean
- Harden checkout completion and refund handling [#1331](https://github.com/duncanmcclean/simple-commerce/issues/1331) by @duncanmcclean
- Bump shivammathur/setup-php from 2.40.0 to 2.41.0 [#1330](https://github.com/duncanmcclean/simple-commerce/issues/1330) by @dependabot



## v8.2.2 (2026-12-04)

### What's fixed
- Check permissions in coupon & tax controllers [#1326](https://github.com/duncanmcclean/simple-commerce/issues/1326) by @duncanmcclean



## v8.2.1 (2026-11-30)

### What's fixed
- Fix `CouponFieldtype` error when an order references a deleted coupon [#1323](https://github.com/duncanmcclean/simple-commerce/issues/1323) by @duncanmcclean



## v8.2.0 (2026-11-30)

### What's new
- Add the four Indonesian provinces created in 2022 [#1320](https://github.com/duncanmcclean/simple-commerce/issues/1320) by @FSA-G



## v8.1.2 (2026-11-05)

### What's fixed
- Mention end date for security fixes [#1310](https://github.com/duncanmcclean/simple-commerce/issues/1310) by @duncanmcclean
- Fix Mollie order lookup and PayPal capture status in webhooks [#1313](https://github.com/duncanmcclean/simple-commerce/issues/1313) by @terminalstate
- Harden customer profile access [#1315](https://github.com/duncanmcclean/simple-commerce/issues/1315) by @duncanmcclean

### Breaking changes

This security update changes access to saved customer information. Please review custom checkout forms and integrations before upgrading.

- Customers must be logged in to read or update their saved profile information.
- For guests, `customer` and `customer_id` are no longer available in cart JSON responses or cart tags. Custom JavaScript and forms relying on these values, saved-profile prefilling, or guest profile updates will need adjusting.
- Customer and order-history tags now require the matching customer to be logged in. Purchasing products with a previous-purchase requirement also requires the matching customer to be logged in.



## v8.1.1 (2026-11-04)

### What's fixed
- Harden email address validation [#1289](https://github.com/duncanmcclean/simple-commerce/issues/1289) by @duncanmcclean
- Harden CP authorization [#1295](https://github.com/duncanmcclean/simple-commerce/issues/1295) by @duncanmcclean
- Cart & checkout tweaks [#1297](https://github.com/duncanmcclean/simple-commerce/issues/1297) by @duncanmcclean
- Harden customer handling [#1299](https://github.com/duncanmcclean/simple-commerce/issues/1299) [#1302](https://github.com/duncanmcclean/simple-commerce/issues/1302) by @duncanmcclean
- Harden payment gateways [#1298](https://github.com/duncanmcclean/simple-commerce/issues/1298) by @duncanmcclean
- Cap cart line item quantities [#1301](https://github.com/duncanmcclean/simple-commerce/issues/1301) by @duncanmcclean
- Fix gateway webhooks on Laravel 13 [#1306](https://github.com/duncanmcclean/simple-commerce/issues/1306) by @duncanmcclean

### Breaking changes
This release fixes several security issues, including two changes to customer handling:

- Updating an existing customer's email through `sc:cart` or `sc:checkout` now requires that customer to be logged in. Otherwise, entering a different email links the cart to another customer or creates a new one, leaving the original profile unchanged.
- The `/!/simple-commerce/customer` endpoints now require the requested customer to be attached to the current cart or belong to the logged-in user. Other requests return `403 Forbidden`.



## v8.1.0 (2026-03-17)

### What's new
- Supports Laravel 13 [#1264](https://github.com/duncanmcclean/simple-commerce/issues/1264) by @duncanmcclean



## v8.0.0 (2026-01-28)

Simple Commerce has been replaced by [Cargo](https://builtwithcargo.dev), the natural evolution of Simple Commerce.

Cargo takes everything you love about Simple Commerce and makes it better in every possible way, while simplifying the core model to improve consistency and reliability.

Some of the key differences include:

* **A complete re-working of carts & orders** to ultimately make things faster and more reliable.
* **A redesigned Control Panel UI**, ensuring your admins can get what they need at a glance.
* **A massive overhaul to discounting**, allowing for automatic site-wide discounts, as well as traditional coupon-style discounts.
* **Pre-built checkout page**, allowing you to level up your customer's purchasing experience.

Simple Commerce v8 is the final major version of Simple Commerce. It supports Statamic 6 and is intended to give you time to migrate existing projects to Cargo.

Before upgrading, please review the [v7 → v8 upgrade guide](https://simple-commerce.duncanmcclean.com/upgrade-guides/v7-to-v8) in case you need to make any manual changes.

### What's new
- Statamic 6 support
- Refreshed the Product Variants fieldtype

### What's changed
- Dropped support for PHP 8.2 and Laravel 11



## v8.0.0-alpha.3 (2026-01-09)

### What's fixed
- Sort out temporary JS imports #1259 by @duncanmcclean
- Update status log stack #1260 by @duncanmcclean



## v8.0.0-alpha.2 (2025-12-22)

### What's improved
- Dropped support for Laravel 11 #1252 by @duncanmcclean

### What's fixed
- A bunch of Control Panel UI bugs



## v8.0.0-alpha.1 (2025-08-21)

Simple Commerce has been replaced by [Cargo](https://builtwithcargo.dev), the natural evolution of Simple Commerce. It takes everything you love about Simple Commerce and makes it better in every possible way. Some of the big changes include...

* **A complete re-working of carts & orders** to ultimately make things faster and more reliable.
* **A redesigned Control Panel UI**, ensuring your admins can get what they need at a glance.
* **A massive overhaul to discounting**, allowing for automatic site-wide discounts, as well as traditional coupon-style discounts.
* **Pre-built Checkout Page**, allowing you to level up your customer's purchasing experience.

Simple Commerce v8 is the last major version of Simple Commerce, giving you time to migrate to Cargo. You should read the [upgrade guide](https://github.com/duncanmcclean/simple-commerce/blob/main/docs/upgrade-guides/v7-to-v8.md) before upgrading, in case you need to make any manual changes.

### What's new

- Statamic 6 support #1236 by @duncanmcclean
- Refreshed the Product Variants fieldtype

### What's changed

- Dropped support for PHP 8.2 and Laravel 10
