# DealNest — Hostinger affiliate comparison site

DealNest is a PHP site for listing Amazon India and Flipkart products and comparing their current retailer offers. You add the product page URLs; the site requests product details and prices from the connected affiliate APIs. There are no sample products or manually entered price fields.

## Requirements

- PHP 8.1+ with `curl`, `json`, `mbstring`, and `iconv`
- Apache-compatible hosting with `.htaccess` enabled
- HTTPS and PHP write access to `data/`

## Deploy on Hostinger

1. In hPanel, open **Websites → Manage site → Advanced → Git** and connect `sanjay-innerxpro/dealdost`, branch `main`.
2. Set the deployment directory to the document root for `deal.smartsoch.store` (usually `public_html` for the subdomain), then deploy.
3. Open `https://deal.smartsoch.store/install.php` and create the admin password. Setup creates an empty catalog; it does not publish example products or prices.
4. Sign in at `https://deal.smartsoch.store/admin.php`.
5. In **Retailer API settings**, enter the credentials issued by Amazon Creators API and Flipkart Affiliate API, then save them. Keep the secrets in this admin form; they are stored in the server's protected `data/` folder and are not committed to Git.
6. Add products with the full Amazon India `/dp/ASIN` URL, Flipkart URL containing a `pid`, or both. For a direct comparison of the same product, add its URL from each retailer. DealNest fetches the title, current offer price, image, available product details, and affiliate destination from each API.
7. Once the first successful lookup is saved, the product can appear publicly. The public catalog hides offers that are out of stock, have no current price, or have not refreshed successfully in the last 24 hours.
8. Add the scheduled refresh URL shown at the bottom of the admin page to **hPanel → Advanced → Cron Jobs**, set it to run every six hours, and keep that URL private. You can also use **Refresh prices now** in admin.

The deployment is code-complete, but the live catalog stays empty until you save your retailer credentials and add product links. Each retailer API only returns offers for products it recognizes from that retailer's own product URL; a single retailer URL cannot guarantee an exact matching SKU at the other store.

## Affiliate clicks and disclosures

Product buttons pass through `out.php`, which records an aggregate product/store click and redirects to the affiliate URL returned by the retailer API. The site does not collect shopper identities, orders, or commissions. Add any disclosures required by your affiliate agreements and local rules before promotion.

Prices can vary by location and availability. The product page tells shoppers to confirm the final price with the retailer before purchase. DealNest hides stale prices rather than continuing to show them as current.

## Data, credentials, and backups

The one-time installer creates `config.php`, `data/products.json`, `data/clicks.csv`, and `data/installed.lock`. API credentials, Amazon token cache, and the scheduled-sync key are also kept under `data/`. `.gitignore` excludes these runtime files, and `data/.htaccess` denies direct web access. Keep the generated data folder when deploying code updates; back it up before changing deployment settings. **Download backup** in admin exports the product catalog and affiliate URLs, so keep that file private.

The `main` branch is the source deployed by Hostinger. Push code changes to GitHub and redeploy or let Hostinger's Git deployment auto-deploy. See [Hostinger's Git deployment instructions](https://www.hostinger.com/support/1583302-how-to-deploy-a-git-repository-in-hostinger/).
