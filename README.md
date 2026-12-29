# Comora

A flexible, modular commerce foundation built with Laravel.

**Build commerce your way.**

Comora is a starting point for e-commerce sites, product catalogs, B2B commerce, and business-specific commerce solutions. It uses Laravel’s native directory structure and PSR-4 autoloading. As commerce capabilities grow, related business logic can be grouped into modules inside one application, with Laravel handling HTTP, console, and persistence at the boundaries.

## Run with Docker

With Docker Engine and Compose available, create the container environment file once from the repository root.

```sh
(
    umask 077
    set -C
    printf 'COMORA_APP_KEY=base64:%s\nCOMORA_DB_PASSWORD=%s\n' \
        "$(openssl rand -base64 32)" "$(openssl rand -hex 32)" > .env.docker
)
```

Build both Laravel images from the same Dockerfile and start the Compose project.

```sh
docker compose --env-file .env.docker up -d --build
```

| Service | Image | Local URL |
| --- | --- | --- |
| App | `comora-app:local` | [http://127.0.0.1:18473](http://127.0.0.1:18473) |
| Admin | `comora-admin:local` | [http://127.0.0.1:18474](http://127.0.0.1:18474) |

Both services expose `/up` and share PostgreSQL and Redis. The `migrate` service uses the app image to apply pending migrations before either web service starts. PostgreSQL stores its data in a named volume. Keep `.env.docker` to reuse the app key and database password on later runs.

Load the example catalog from the MGA demo and create your first admin account.

```sh
docker compose --env-file .env.docker exec app php artisan db:seed --class=CatalogSeeder
docker compose --env-file .env.docker exec admin php artisan comora:make-admin admin@example.com
```

The seeder adds missing demo products and keeps existing edits. The admin command prompts for a name and password. Sign in on the admin port to manage categories, parts, brands, compatible forklift models, and quote requests.

Build either image on its own with the corresponding Dockerfile target.

```sh
docker build --target app -t comora-app:local .
docker build --target admin -t comora-admin:local .
```

Start again with `docker compose --env-file .env.docker up -d --no-build --pull never`. Stop the containers with `docker compose --env-file .env.docker stop`.

## Admin permissions

In **Cài đặt → Tài khoản**, administrators can assign a staff role or enable **Quyền quản trị**. Leaving both unset removes access to the admin panel. The staff-role migration preserves access for existing administrators.

| Role | Access |
| --- | --- |
| Bán hàng | Process quotes, convert them to orders, create manual orders, and update order contact details and notes. New orders start pending and unpaid. |
| Kho | Maintain the catalog, stock, and own media. Confirm or cancel orders individually or in bulk, and update carriers and tracking numbers. |
| Kế toán | View order amounts and history, and record payments. |
| Quản trị viên | All admin modules, including the full dashboard, account roles, storefront settings, content, and order and quote CSV exports. |

## Catalog and quote workflow

- PostgreSQL stores two-level categories, brands, forklift models, products, and product-to-model compatibility. Prices are whole VND amounts. An empty price displays a request for a quote.
- The quote cart uses a Laravel session. A submitted request stores customer contact details and a snapshot of the part name, SKU, quantity, and listed price for each selected item. In **Vận hành → Yêu cầu báo giá**, staff can confirm unit prices and create one order per request with line items. Creating the order closes the request and links to the order.
- In **Vận hành → Đơn hàng**, staff can copy the order number, update the delivery status and internal notes, and record the total amount received. Customers can check delivery and payment status with the order number and the phone number on the order. **Tổng quan** shows orders awaiting confirmation and storefront visit counts.
- To enter a phone or in-person order, use **Tạo đơn hàng → Thêm mặt hàng**. Select a catalog product and its variant when applicable, then confirm the quantity and unit price. The form calculates the total from line amounts, discounts, shipping, and tax. Orders without catalog items can still use manually entered totals.
- Moving an order into fulfillment deducts stock from its linked products or variants. Cancelling restores the quantities recorded by that order. Confirm the inventory count before processing items with unknown stock. The **Hết hàng** views in **Tổng quan** and **Sản phẩm** count only products with known zero stock, including configurable products whose variants all have zero stock.
- Open **Danh mục → Tồn kho** to see every product and variant with its quantity on hand, filter by category or by low, empty, or uncounted stock, type a new quantity straight into the table, or record **Nhập kho**, **Xuất kho**, or **Kiểm kê**. Select a row to preview the product. Items without a known quantity need a count first. These changes appear in **Lịch sử điều chỉnh tồn kho**; order deductions stay in the order.
- In a product form, use **Hiển thị tồn kho trên cửa hàng** to choose whether customers see its stock on the storefront and in the quote cart. Existing products with variants start with it on, and all others start with it off. The **Tồn kho** page has the same switch on each row, under **Khách thấy**.
- On **Sản phẩm**, **Nhập Excel** creates products from the template offered in its dialog. Pictures can be inserted in the sheet (floating, Excel's Place in Cell, or WPS) or given as https links. The template's example rows are never imported. Existing SKUs are rejected, and any invalid row rejects the whole file.
- On **Tồn kho**, **Xuất Excel** downloads the filtered items. Fill in **Tồn mới** and upload the file with **Nhập Excel**; blank rows stay unchanged. If any row is invalid, or its stock changed after the export, nothing is saved.
- Open **Đơn hàng → Lịch sử** to see who created the order or changed its status, payment status, amount received, or total. Each entry shows the time and the previous and new values. The log starts when the feature is deployed.
- Use **Đơn hàng → Cập nhật tiến độ** to enter the carrier and tracking number. The customer can see these details after verifying the order number and phone number. Shipping changes also appear in the order history.
- Blade renders the home, category, and product pages on the server. Public pages have canonical URLs and metadata, product pages include `Product` JSON-LD, and `/sitemap.xml` lists published products and their categories. Search results, the quote cart, and the admin use `noindex`.
- Set `COMORA_APP_URL` and `COMORA_ADMIN_URL` to the deployed origins in the Compose environment. The public URL supplies the base for canonical URLs and the sitemap.

## Storefront themes

Open **Cài đặt → Liên hệ cửa hàng** to edit and reorder storefront phone numbers. The first entry supplies the main call button across themes. The MGA theme also shows the full list and shares it with the live homepage editor.

Open **Giao diện cửa hàng** in the admin to browse the storefront theme previews. Select a theme to edit its branding, cover content and product placeholder. **Lưu giao diện** saves that theme’s settings. **Lưu và áp dụng** also makes the selected theme live. The active theme is marked **Đang sử dụng** and can open the live homepage editor. Admin follows the active storefront theme by default. A separate admin preset is optional.

Open **Cài đặt → Menu cửa hàng** to manage header and footer links per theme. MGA also supports a custom category menu with one level of subitems. Editing a theme's menu does not activate that theme. Use **Khôi phục menu mặc định** to restore its default links.

Under **Giao diện cửa hàng → Ảnh mặc định sản phẩm**, set each theme to its built-in illustration, the neutral illustration, or a custom HTTPS image URL. The product image takes priority when present.

The MGA theme uses the approved demo's local artwork and layout. Catalog links, product prices, the quote cart, and contact submissions use Laravel. Both themes share the same products, canonical URLs, sitemap, and quote requests.

To add a theme, register its key and label in `App\Storefront\Storefront::THEMES`, and create Blade templates under `resources/views/store/themes/<key>`. Missing page templates fall back to the shared storefront views. Place public assets under `public/themes/<key>`.

## Admin Theme Builder

Open **Cài đặt → Giao diện quản trị** in Filament to create and preview named admin themes. The preview uses the admin layout and sample records, with desktop, phone, light and dark views. Edit the display name, HTTPS logo URL, accent, sidebar and light background colors, or corner radius to see the changes as you work.

**Lưu bản nháp** saves your edits. **Lưu và áp dụng** publishes them across the admin panel. **Dùng giao diện cửa hàng** resumes automatic synchronization and keeps the saved custom themes.

### Admin design system

- [Design tokens](public/themes/admin/tokens.css) define a 4 px spacing grid, 16–32 px page padding and 16–24 px section padding. Use 8 px between actions and 24 px between form sections and action areas.
- Use 12 px for supporting labels, 14 px for controls and body copy, 16 px for section titles, and 24–30 px for page titles. Use the system font stack.
- Use a filled accent button for the primary action, a neutral outline for secondary actions, and the danger variant for destructive actions. Standard buttons are at least 40 px high and compact controls are at least 32 px. Use a shared `admin-form-actions` row at the end of custom forms.
- Use sentence case and start action labels with a verb. Use **Giao diện cửa hàng** for the public site, **Giao diện quản trị** for the admin, and **Mặc định** for default settings. Use **Lưu** for form changes and **Xuất bản** when making a live-editor draft public.

## Image storage

To upload images from admin, set these variables in `.env.docker` for Compose or in `.env` for a native installation:

```dotenv
S3_ENDPOINT=https://objects.example.com
S3_REGION=us-east-1
S3_BUCKET=comora-media
S3_ACCESS_KEY_ID=
S3_SECRET_ACCESS_KEY=
S3_PUBLIC_URL=https://media.example.com
S3_USE_PATH_STYLE_ENDPOINT=true
```

Use the provider's S3 API address for `S3_ENDPOINT`, and use the public HTTPS address of the bucket or CDN for `S3_PUBLIC_URL`. Include the bucket in that public address if the gateway uses path-style URLs, for example `https://objects.example.com/comora-media`. The public address must serve reads under `images/`. Set the region and path-style flag to match the provider. The admin credentials need write access under `images/`.

Apply updated Compose settings with `docker compose --env-file .env.docker up -d admin`. Open **Chọn ảnh** beside an image field to choose an existing image or upload a new one, then save the form to attach its public URL. Existing image paths and HTTPS links remain valid. [Laravel S3-compatible storage](https://laravel.com/docs/13.x/filesystem#amazon-s3-compatible-filesystems)

### Product pictures over SFTP

Staff can drop pictures over SFTP, and the scheduler attaches them to products by SKU every minute. `LOC-01.jpg` becomes the cover if the product has none, and `LOC-01_2.jpg` joins the gallery. Existing pictures are never replaced.

Set `SFTP_ACCOUNTS` in `.env.docker`, one `account=admin email` pair per person. That admin account owns the pictures and needs permission to manage media and products.

```dotenv
SFTP_ACCOUNTS=lan=lan@example.com,minh=minh@example.com
SFTP_BIND=127.0.0.1:2222
```

Save each person's SSH public key as `docker/sftp/keys/<account>.pub`. Passwords are not accepted. Then start the services, and run the same command again after changing accounts or keys.

```bash
docker compose --env-file .env.docker --profile sftp up -d --build --force-recreate sftp scheduler
```

Each account sees three folders: `cho-xu-ly` for new pictures, `da-xong` for attached ones, and `loi` for rejected ones with the reason in a `.txt` file. Files in the last two are deleted after 30 days.

Open **Nội dung → Tệp của tôi** to browse and download your uploads. The image picker shows public images uploaded by your account. Public images are readable by URL. Private uploads accept images, PDF and plain text up to 5 MB and are downloaded through the authenticated admin. Grant the admin credentials read and write access under `private-media/` and keep that prefix outside public bucket and CDN policies. Files uploaded before the library was introduced retain their existing URLs.

## Admin kit

Comora uses the open-source Filament 5 and Livewire packages under the MIT license. Admin forms, tables, login, and navigation run locally with the Compose stack and require no paid plugin, service account, or license key. [Filament license](https://github.com/filamentphp/filament/blob/v5.12.6/LICENSE.md) · [Livewire license](https://github.com/livewire/livewire/blob/v4.4.12/LICENSE.md)

## Native requirements

- PHP 8.6 with Laravel’s required extensions, `pdo_pgsql`, and `intl` for Filament. Pest also requires the PHP XML extensions and Mbstring. Run `composer check-platform-reqs` after installation to check the active PHP runtime. [Laravel deployment requirements](https://laravel.com/docs/13.x/deployment#server-requirements)
- Composer 2.
- A running PostgreSQL 18 server and the PostgreSQL client tools. Use PostgreSQL for local development, tests, and production. [PostgreSQL downloads](https://www.postgresql.org/download/)

## Local setup

From the repository root, install dependencies and create the local environment files.

```sh
composer install
cp .env.example .env
cp .env.testing.example .env.testing
```

Create the development and testing databases on your local PostgreSQL server. These commands use the example `postgres` login and prompt for its password if the server requires one. Use the database owner role for your installation.

```sh
createdb -h 127.0.0.1 -p 5432 -U postgres comora
createdb -h 127.0.0.1 -p 5432 -U postgres comora_testing
```

Set the local database credentials in both environment files. Keep `DB_DATABASE=comora` in `.env` and `DB_DATABASE=comora_testing` in `.env.testing`. Each copy of the application needs its own key.

```sh
php artisan key:generate
php artisan key:generate --env=testing
php artisan migrate
php artisan migrate --env=testing
php artisan db:seed --class=CatalogSeeder
php artisan serve --port=18473
```

To run the admin natively in another terminal, publish its Filament assets and start Laravel with the admin environment.

```sh
APP_SURFACE=admin php artisan filament:assets
APP_SURFACE=admin php artisan comora:make-admin admin@example.com
APP_SURFACE=admin APP_NAME='Comora Admin' APP_LOCALE=vi APP_URL=http://127.0.0.1:18474 php artisan serve --port=18474
```

For production, set `APP_ENV=production` and `APP_DEBUG=false`. Provide the public `APP_URL`, app key, and PostgreSQL connection credentials through the deployment environment. Point the web server document root to `public/`. [Laravel deployment guide](https://laravel.com/docs/13.x/deployment)

## Tests and formatting

```sh
php artisan migrate --env=testing
composer test
composer lint
```

Pest uses PostgreSQL and the dedicated `comora_testing` database. The database test rolls back its writes in a transaction. GitHub Actions provisions PostgreSQL 18, applies migrations to the testing database, and runs both checks. Run `vendor/bin/pint` to apply formatting locally.

## Contributing

Open an issue for proposed features or changes to module boundaries. Keep pull requests focused and include tests for changed behavior. Follow Laravel conventions, keep business rules independent of controllers and views, and use migrations for schema changes. Run Pest and Pint before opening a pull request, and keep local environment files and credentials out of Git.

## License

[MIT](LICENSE)

## Import the Phụ Tùng Xe Nâng database

Apply the migrations, then stream the original PostgreSQL text dump into the importer. The dump stays outside the repository and Docker image.

```sh
docker compose --env-file .env.docker exec -T app php artisan migrate --no-interaction
docker compose --env-file .env.docker exec -T app php artisan comora:import-legacy - --dry-run < /absolute/path/source-dump.sql
docker compose --env-file .env.docker exec -T app php artisan comora:import-legacy - < /absolute/path/source-dump.sql
```

The importer reads an allowlist of PostgreSQL COPY blocks as data and writes through Laravel in one PostgreSQL transaction. A dry run rolls back the writes. Imported UUIDs prevent duplicate products, inquiries, orders, or articles on a repeat run. On the first run, the importer updates the original demo products by their known slugs and keeps their IDs and local thumbnail paths.

The catalog uses a two-level category tree, one primary category per product, optional manufacturer and compatibility records, and a gallery stored with the product. Contact prices remain blank. Historical orders preserve the original VND amounts, including fractional values in source shipping and totals. Staff can view and update delivery status under **Vận hành → Đơn hàng**, handle inquiries under **Yêu cầu báo giá**, and edit the Vietnamese posts under **Nội dung → Bài viết**.

Account credentials, customer accounts, sessions, analytics, and integration configuration stay in the source. The target stores contact details only with the corresponding orders and inquiries. Source image URLs are retained for recovery because the old CDN returns HTTP 403. The importer uses existing local demo assets where available.
