# Configuration Guide

This guide walks you through setting up `config.php` for EcomAIBridge.

```bash
cp config.example.php config.php
```

Open `config.php` in any text editor and follow the sections below.

---

## 1. Platform

Set this to the ecommerce platform your store runs on.

```php
'platform' => 'opencart',
```

| Value | Platform |
|-------|----------|
| `woocommerce` | WooCommerce (WordPress) |
| `opencart` | OpenCart 3.x or 4.x |
| `prestashop` | PrestaShop 1.7 or 8.x |

> **Other platforms:** Only the three platforms above are supported out of the box. If you have a different platform (Magento, Shopify, etc.), you would need to create a custom connector by implementing the `ConnectorInterface`. See [CONTRIBUTING.md](../CONTRIBUTING.md) for details.

---

## 2. Database

Enter the **same database credentials** your store uses. You can find these in your store's own config file:

| Platform | Where to find credentials |
|----------|--------------------------|
| WooCommerce | `wp-config.php` in your WordPress root |
| OpenCart 3.x | `config.php` in your OpenCart root |
| OpenCart 4.x | `config.php` in your OpenCart root |
| PrestaShop | `app/config/parameters.php` |

```php
'db' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'your_database_name',    // Database name from your store config
    'user' => 'your_db_user',          // Database username
    'pass' => 'your_db_password',      // Database password
    'prefix' => 'oc_',                 // Table prefix (see below)
    'charset' => 'utf8mb4',
    'persistent' => false,
    'timeout' => 30,
],
```

### Table prefix by platform

| Platform | Default prefix | Where to check |
|----------|---------------|----------------|
| WooCommerce | `wp_` | `$table_prefix` in `wp-config.php` |
| OpenCart | `oc_` | `DB_PREFIX` in your OpenCart `config.php` |
| PrestaShop | `ps_` | `database_prefix` in `parameters.php` |

> **Important:** The prefix must match exactly, including the underscore.

---

## 3. Security

Generate a random API key. This is used to authenticate requests to protected endpoints (actions, cache clear).

```php
'security' => [
    'api_key' => 'your-random-api-key-here',
    ...
],
```

**How to generate a key:**

- **Linux/Mac:** `openssl rand -hex 32`
- **Windows (PowerShell):** `[System.Guid]::NewGuid().ToString() + [System.Guid]::NewGuid().ToString()`
- **Online:** Any random string generator (32+ characters recommended)

The `allowed_ips` array can restrict access to specific IPs. Leave empty `[]` to allow all.

---

## 4. API Base URL

Set this to the public URL where EcomAIBridge is accessible.

```php
'api' => [
    'base_url' => 'https://yourstore.com/ecomaibridge',
    ...
],
```

For local development:
```php
'base_url' => 'http://localhost/ecomaibridge',
```

---

## 5. Store Metadata

This information is passed to AI systems to give them context about your store.

```php
'store' => [
    'name' => 'My Awesome Store',
    'description' => 'We sell electronics and gadgets',
    'currency' => 'USD',
    'locale' => 'en_US',
    'timezone' => 'UTC',
],
```

---

## 6. Platform-Specific Settings

Only the section matching your `platform` value is used. You can ignore the others.

### OpenCart

```php
'opencart' => [
    'table_prefix' => 'oc_',
    'language_id' => 1,              // Default language ID in your store
    'store_id' => 0,                 // 0 = default store (multi-store setups may differ)
    'image_base_url' => 'https://yourstore.com',  // Store URL for building image paths
    'stock_status_map' => [          // Maps your store's stock status names to standard values
        'In Stock' => 'in_stock',
        'Out Of Stock' => 'out_of_stock',
        'Pre-Order' => 'preorder',
        '2-3 Days' => 'in_stock',
    ],
],
```

> **Note:** `image_base_url` should be your store's root URL (no trailing slash). Product images will be served as `{image_base_url}/image/catalog/...`

### WooCommerce

```php
'woocommerce' => [
    'table_prefix' => 'wp_',
    'product_types' => ['simple', 'variable', 'grouped', 'external'],
    'include_variations' => false,    // Set true to include WooCommerce product variations
    'stock_status_map' => [
        'instock' => 'in_stock',
        'outofstock' => 'out_of_stock',
        'onbackorder' => 'preorder',
    ],
],
```

---

## 7. AI Chat Widget (Optional)

To enable the built-in AI chat widget on your store, configure the `chat` section with your LLM provider.

```php
'chat' => [
    'enabled' => true,
    'provider' => 'claude',
    'api_key' => 'sk-ant-...',       // Your LLM API key
    'model' => '',                    // Leave empty for provider default
    'max_tokens' => 1024,
    'rate_limit' => 10,              // Requests per IP per minute
],
```

### Supported providers

| Provider | `provider` value | API key format | Default model |
|----------|-----------------|----------------|---------------|
| Claude | `claude` | `sk-ant-...` | claude-sonnet-4 |
| OpenAI | `openai` | `sk-...` | gpt-4o-mini |
| Gemini | `gemini` | `AIza...` | gemini-2.5-flash |
| DeepSeek | `deepseek` | `sk-...` | deepseek-chat |
| Groq | `groq` | `gsk_...` | llama-3.1-8b-instant |
| Mistral | `mistral` | — | mistral-small-latest |
| OpenRouter | `openrouter` | `sk-or-...` | google/gemma-3-27b-it:free |
| GLM (ZhipuAI) | `glm` | — | glm-4.5-flash |
| Custom | `custom` | — | (set `model` manually) |

For `custom` provider, also set `base_url` to any OpenAI-compatible API endpoint.

### Embedding the widget

Add this before `</body>` in your store's template:

```html
<script src="https://yourstore.com/ecomaibridge/widget.js"></script>
```

---

## 8. Widget Appearance (Optional)

Customize the chat widget look and feel:

```php
'widget' => [
    'theme' => '#2563eb',            // Theme color (any hex color)
    'position' => 'right',           // 'right' or 'left'
    'title' => 'Ask AI',             // Header title
    'welcome' => 'Hi! How can I help you find the right product?',
    'placeholder' => 'Ask about our products...',
],
```

---

## 9. Debug Mode

Enable during initial setup to see detailed errors. **Disable in production.**

```php
'debug' => [
    'enabled' => true,
    'log_queries' => true,
    'show_errors' => true,
    'profiling' => false,
],
```

---

## Verify Your Setup

After saving `config.php`, visit:

```
http://yourstore.com/ecomaibridge/ai/status.json
```

You should see:

```json
{
    "success": true,
    "data": {
        "status": "ok",
        ...
    }
}
```

If you get an error, enable debug mode (section 9) and check `logs/error.log` for details.

### Other useful endpoints to test

| Endpoint | What it shows |
|----------|--------------|
| `/ai/status.json` | Health check — confirms DB connection works |
| `/ai/products.json` | Your product catalog (confirms connector works) |
| `/ai/categories.json` | Category tree |
| `/ai/store.json` | Store metadata as seen by AI |
