# WooCommerce compatibility

WooCommerce is optional. The export can publish a product catalog, but it cannot run a shop. The plugin adds a one-click preset when WooCommerce is active: it enables the `product` post type and excludes the pages that need a server.

## What works

- Product pages, including the gallery, price, short description and tabs that render on the server.
- Product category and tag archives.
- The shop page and paginated product archives.
- Product images, `srcset`, and the theme's WooCommerce styles.
- Prices and stock status as they were at export time.

The preset enables the `product` post type because it is not part of the default `post,page` set. Product categories are included through the normal taxonomy discovery.

## What does not work

- Cart, checkout, my account, order confirmation, add payment method and lost password.
- Add-to-cart forms. They become plain markup and cannot change the cart.
- Product search, AJAX filters, layered navigation and load-more grids.
- Session-dependent prices, stock changes, coupons, taxes, shipping and payment.
- Customer accounts, downloads, subscriptions and memberships.

Do not present the result as a working shop. Use a hosted checkout, a payment link or a separate commerce platform when you need to take orders.

## Recommended exclusions

The preset adds these patterns to Settings > Assets & URLs > Exclude URLs:

```
/cart/
/checkout/
/my-account/
/order-received/
/add-payment-method/
/lost-password/
?add-to-cart=
?wc-ajax=
?s=
```

The last three cover add-to-cart links, WooCommerce AJAX endpoints and site search. Add more patterns for plugin-specific account or checkout routes.

## Static mode

Static mode already bypasses cart, checkout and my-account requests, and every logged-in user. The preset is still needed for a normal static export because those URLs would otherwise be crawled and written as pages.

## Checklist

1. Install WooCommerce and create the products you want in the catalog.
2. Open the Static Export screen and apply the recommended exclusions.
3. Confirm Settings > Content lists the `product` post type.
4. Run an export.
5. Open the exported shop and a product page. Confirm images, prices and the category archive.
6. Request `/cart/`, `/checkout/` and `/my-account/`. They must not exist in the export.
7. Keep the real checkout on WooCommerce or a hosted service.

## Notes

- A product page is static: changing a price in WordPress does not update the exported file until the next export.
- Product search and filters need a client-side index or a hosted service.
- The preset is additive. It never removes existing exclusion patterns or other post types.
