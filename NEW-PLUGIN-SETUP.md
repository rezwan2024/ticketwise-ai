# WP Pillar — New Plugin Setup Guide

The `wp-pillar-framework` GitHub repo is a **full plugin scaffold** — not just the framework.
Clone it, rename the namespace, fill in your plugin details, start building.

```
wp-pillar-framework/
├── plugin-entry.php        ← main plugin file
├── composer.json
├── boot/app.php
├── config/plugin.php
├── framework/              ← WP Pillar framework (WPPillar\Framework\* — rename this)
├── app/                    ← your plugin code goes here
└── database/migrations/
```

---

## Step 1 — Clone or download the scaffold

```bash
# Clone into your WordPress plugins folder
cd wp-content/plugins/
git clone https://github.com/rezwan2024/wp-pillar-framework your-plugin-name
cd your-plugin-name

# Remove the origin so you can connect your own repo
git remote remove origin
```

Or download as a ZIP from GitHub and extract into `wp-content/plugins/your-plugin-name/`.

---

## Step 2 — Rename the framework namespace

**This is the most important step.** Every plugin must have its own unique namespace
so PHP never shares framework classes between two plugins on the same site.

The scaffold uses `WPPillar\Framework\*`. Replace it with `YourPlugin\Framework\*` everywhere:

```bash
# Run from inside your plugin root

# 1. Rename in all PHP files (framework, app, boot, database, plugin-entry.php)
find . -name "*.php" ! -path "*/vendor/*" \
  -exec sed -i '' 's/WPPillar\\Framework/YourPlugin\\Framework/g' {} \;

# 2. Rename in composer.json (JSON uses double backslashes)
sed -i '' 's/WPPillar\\\\Framework/YourPlugin\\\\Framework/g' composer.json

# 3. Regenerate autoloader
composer dump-autoload
```

**Real example — building a plugin called "My Invoices":**
```bash
find . -name "*.php" ! -path "*/vendor/*" \
  -exec sed -i '' 's/WPPillar\\Framework/MyInvoices\\Framework/g' {} \;
sed -i '' 's/WPPillar\\\\Framework/MyInvoices\\\\Framework/g' composer.json
composer dump-autoload
```

After this, your plugin uses `MyInvoices\Framework\Database\ORM` — a completely
different PHP class from any other WP Pillar plugin. Zero conflicts guaranteed.

---

## Step 3 — Update `config/plugin.php`

```php
return [
    'name'            => 'My Invoices',
    'slug'            => 'my-invoices',        // unique across all WordPress plugins
    'version'         => '1.0.0',
    'db_prefix'       => 'mi_',               // unique table prefix
    'rest_namespace'  => 'my-invoices/v1',
    'text_domain'     => 'my-invoices',
    'model_namespace' => 'MyInvoices\\App\\Models',
    'min_php'         => '8.1',
    'min_wp'          => '6.3',
];
```

**Rules:**
- `slug` — globally unique, used as admin menu slug and `wp_options` key prefix
- `db_prefix` — globally unique, prefixed to all your table names
- `model_namespace` — must match your PSR-4 `app/Models/` path exactly

---

## Step 4 — Update `composer.json`

Change the `autoload` PSR-4 map to match your plugin namespace:

```json
"autoload": {
    "psr-4": {
        "MyInvoices\\Framework\\": "framework/src/",
        "MyInvoices\\App\\":       "app/"
    },
    "files": [
        "framework/src/Support/helpers.php"
    ]
}
```

Then run:
```bash
composer install
composer dump-autoload
```

---

## Step 5 — Update `plugin-entry.php` header

```php
/**
 * Plugin Name: My Invoices
 * Plugin URI:  https://example.com/my-invoices
 * Description: Invoice management plugin.
 * Version:     1.0.0
 * Requires at least: 6.3
 * Requires PHP: 8.1
 * Author:      Your Name
 * Text Domain: my-invoices
 */
```

Also update the constants at the top of `plugin-entry.php`:
```php
define('MY_INVOICES_VERSION', '1.0.0');
define('MY_INVOICES_PATH',    plugin_dir_path(__FILE__));
define('MY_INVOICES_URL',     plugin_dir_url(__FILE__));
```

And the activation/uninstall hooks — pass your slug and migrations:
```php
Installer::activate('my-invoices', $migrations, $seeders);
Installer::uninstall('my-invoices', $migrations);
```

---

## Step 6 — Update `boot/app.php`

```php
use MyInvoices\Framework\Application;
use MyInvoices\Framework\Database\ORM;
use MyInvoices\App\Providers\AppServiceProvider;

$config = require __DIR__ . '/../config/plugin.php';
$config['plugin_path'] = MY_INVOICES_PATH;
$config['plugin_url']  = MY_INVOICES_URL;

ORM::boot($config);

Application::getInstance($config['slug'])
    ->setConfig($config)
    ->register([AppServiceProvider::class])
    ->boot();
```

---

## Step 7 — Create your first migration

```php
<?php
// database/migrations/CreateInvoicesTable.php

namespace MyInvoices\App\Database\Migrations;

use MyInvoices\Framework\Database\Migration;
use MyInvoices\Framework\Database\ORM;

class CreateInvoicesTable extends Migration
{
    public function up(): void
    {
        ORM::schema()->create('mi_invoices', function ($table) {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        ORM::schema()->dropIfExists('mi_invoices');
    }
}
```

Register it in `plugin-entry.php` `$migrations` array — **creating the file is not enough**:
```php
$migrations = [
    \MyInvoices\App\Database\Migrations\CreateInvoicesTable::class,
];
```

---

## Step 8 — Create your first model

```php
<?php
// app/Models/Invoice.php

namespace MyInvoices\App\Models;

use MyInvoices\Framework\Database\Model;

class Invoice extends Model
{
    protected $table    = 'mi_invoices';
    protected $fillable = ['invoice_number', 'amount'];
}
```

No `BaseModel.php` needed. ORM auto-routes `MyInvoices\App\Models\Invoice`
to the `mi_` connection because `model_namespace` is set in `config/plugin.php`.

---

## Step 9 — Create a controller

```php
<?php
// app/Http/Controllers/InvoiceController.php

namespace MyInvoices\App\Http\Controllers;

use MyInvoices\Framework\Http\Controller;
use MyInvoices\Framework\Http\Request;
use MyInvoices\Framework\Http\Response;
use MyInvoices\App\Models\Invoice;

class InvoiceController extends Controller
{
    public function index(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::forbidden();
        }

        return Response::success(Invoice::all()->toArray());
    }

    public function store(Request $request): \WP_REST_Response
    {
        if (!current_user_can('manage_options')) {
            return Response::forbidden();
        }

        $invoice = Invoice::create([
            'invoice_number' => sanitize_text_field($request->input('invoice_number')),
            'amount'         => (float) $request->input('amount', 0),
        ]);

        return Response::success($invoice->toArray(), 201);
    }
}
```

---

## Step 10 — Register routes

```php
<?php
// app/Http/routes.php

use MyInvoices\App\Http\Middleware\AdminMiddleware;

$router->group(['middleware' => [AdminMiddleware::class]], function ($router) {
    $router->get('/invoices',                  'InvoiceController@index');
    $router->post('/invoices',                 'InvoiceController@store');
    $router->get('/invoices/(?P<id>\d+)',      'InvoiceController@show');
    $router->put('/invoices/(?P<id>\d+)',      'InvoiceController@update');
    $router->delete('/invoices/(?P<id>\d+)',   'InvoiceController@destroy');
});
```

`AdminMiddleware` extends `MyInvoices\Framework\Http\Middleware` and checks `current_user_can('manage_options')`. This is the new pattern — use `Middleware` classes in `group()`, not the legacy `Policy` string.

---

## Summary — the 3 things that make every plugin independent

| What | Where | Effect |
|---|---|---|
| Unique `slug` | `config/plugin.php` | Isolates `wp_options` keys, admin menu, REST namespace |
| Unique `db_prefix` | `config/plugin.php` | Isolates database tables |
| Unique `YourPlugin\Framework\*` namespace | Step 2 sed command | Isolates ALL framework PHP classes — guarantees zero conflict with any other WP Pillar plugin |

---

## Non-negotiable rules

| Rule | Why |
|---|---|
| Always run the Step 2 namespace rename | Without it, two plugins share the same PHP class — last one to load corrupts the other |
| Register every migration in `$migrations` array in `plugin-entry.php` | WP Pillar only runs migrations listed there — the file alone does nothing |
| Always pass slug to `Installer::activate('your-slug', ...)` | Slug is the `wp_options` key for idempotency tracking |
| `sanitize_*` all input before `Model::create()` | Never pass raw request data to Eloquent |
| `if (!defined('ABSPATH')) { exit; }` at top of every PHP file | Blocks direct file access |
| ALTER TABLE on a live site → run SQL directly, then add migration to `wp_options` ran list | Deactivate/reactivate on a live site is destructive — never use it for schema changes |
