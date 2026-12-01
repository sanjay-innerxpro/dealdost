# DealNest — Hostinger + Git deployment

This is a self-hosted PHP storefront. It runs on a standard Apache shared-hosting plan and does not need Node, a framework, a cron job, or a database.

## Requirements

- PHP 8.1 or newer with `json` and `mbstring`
- Apache hosting with `.htaccess` enabled
- HTTPS on your domain
- PHP write access to the `data/` directory

## Put this project in your Git repository

Create a new, empty GitHub repository for DealNest. Keep it separate from any other website or Laravel application. From this project folder, connect and push it:

```sh
git remote add origin https://github.com/YOUR-USERNAME/dealnest-hostinger.git
git push -u origin main
```

Replace `YOUR-USERNAME` with your GitHub username. The Git ignore rules keep the generated admin password, live catalog, and click log out of Git.

## Deploy from GitHub in Hostinger

1. In hPanel, open **Websites → Manage site → Advanced → Git**.
2. Connect GitHub and authorize the new DealNest repository.
3. Select the `main` branch and set the deployment root to `public_html` (or an empty directory for a subdomain).
4. Deploy the repository. The project root already contains `index.php` and `.htaccess`.
5. Open `https://your-domain.example/install.php`, set a strong admin password, and finish setup.
6. Sign in at `/admin.php`. Edit or delete the demo listings; add current prices and paste each retailer's affiliate URL.
7. Test search, comparison, and every store button on your domain before sharing it.

Hostinger's Git deployment can auto-deploy later pushes to the selected branch. Choose an empty deployment directory or back up the existing files first: deploying a repository can replace files in its target directory. See [Hostinger's Git deployment instructions](https://www.hostinger.com/support/1583302-how-to-deploy-a-git-repository-in-hostinger/).

## How affiliate links work

In the admin area, each store offer has its own price and URL. Paste the full tracked URL issued by that retailer's affiliate program. The store button first opens DealNest's `/out.php` endpoint, records the product/store click, then redirects to the URL. If the URL is blank, it goes to a retailer search page and does **not** earn commission.

The starter listings are marked as demo data and use example prices. Replace or remove them before promoting the site. DealNest does not currently sync retailer catalogs or prices automatically; that requires approved affiliate feed/API access and credentials. The click report counts outbound clicks only; it does not report confirmed orders or commissions.

## Installer, data, and backups

The one-time installer writes `config.php`, `data/products.json`, `data/clicks.csv`, and `data/installed.lock`. Keep `data/` writable by PHP. On cPanel, begin with directory permission `755`; follow your host's ownership guidance if setup reports a write error. The installer locks after setup. `config.php` and `data/` are denied by Apache `.htaccess`, and `config.php` also refuses direct execution.

Use **Download backup** in the admin area to save the catalog. Keep the JSON backup private because it contains affiliate URLs. Back up the catalog and click log before updating the code. Avoid committing generated data; `.gitignore` excludes it.

If Hostinger Git deploys to a folder that already contains the live catalog, back up `data/` before redeploying. The PHP package is designed to preserve the untracked data files, but a provider's deployment cleanup behavior may vary.

## Security note for non-Apache hosting

The `.htaccess` protections apply to Apache. If the host uses Nginx without Apache compatibility, add equivalent deny rules for `data/`, `config.php`, `common.php`, and `template.html` before using this package.
