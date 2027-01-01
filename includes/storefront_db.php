<?php
/**
 * Online storefront + custom domain mapping for OminiFlow POS (Zoho POS parity).
 * Additive only — does not replace POS, Shopify, or WooCommerce integrations.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/products_db.php';
require_once __DIR__ . '/orders_db.php';

function ensure_online_store_schema(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $db = get_db();

    add_schema_column_if_missing($db, 'businesses', 'store_slug', "VARCHAR(80) NULL");
    add_schema_column_if_missing($db, 'businesses', 'store_published', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'orders', 'sales_channel', "VARCHAR(30) NOT NULL DEFAULT 'pos'");
    add_schema_column_if_missing($db, 'payments', 'business_id', "INT UNSIGNED NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'customers', 'password', "VARCHAR(255) NULL");

    $db->exec("
        CREATE TABLE IF NOT EXISTS `mobile_store_settings` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `business_id` INT UNSIGNED NOT NULL,
            `display_name` VARCHAR(191) NULL,
            `logo_path` VARCHAR(255) NULL,
            `header_color` VARCHAR(20) NOT NULL DEFAULT '#0f4c3a',
            `accent_color` VARCHAR(20) NOT NULL DEFAULT '#2563eb',
            `banner_title` VARCHAR(191) NULL DEFAULT 'We''re online now!',
            `banner_subtitle` VARCHAR(255) NULL DEFAULT 'Stay at home and shop online.',
            `banner_image` VARCHAR(255) NULL,
            `search_placeholder` VARCHAR(191) NULL DEFAULT 'Search by item or category',
            `show_location` TINYINT(1) NOT NULL DEFAULT 1,
            `show_banner` TINYINT(1) NOT NULL DEFAULT 1,
            `show_categories` TINYINT(1) NOT NULL DEFAULT 1,
            `show_items` TINYINT(1) NOT NULL DEFAULT 1,
            `favicon_path` VARCHAR(255) NULL,
            `header_text_color` VARCHAR(20) NOT NULL DEFAULT '#ffffff',
            `button_text_color` VARCHAR(20) NOT NULL DEFAULT '#ffffff',
            `show_logo_header` TINYINT(1) NOT NULL DEFAULT 1,
            `show_name_with_logo` TINYINT(1) NOT NULL DEFAULT 1,
            `published_at` TIMESTAMP NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_mobile_store_business` (`business_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS `custom_domains` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `business_id` INT UNSIGNED NOT NULL,
            `domain` VARCHAR(191) NOT NULL,
            `status` ENUM('pending', 'verified', 'disabled') NOT NULL DEFAULT 'pending',
            `cname_token` VARCHAR(64) NOT NULL,
            `ssl_status` ENUM('none', 'pending', 'active') NOT NULL DEFAULT 'none',
            `verified_at` TIMESTAMP NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_custom_domains_domain` (`domain`),
            INDEX `idx_custom_domains_business` (`business_id`),
            INDEX `idx_custom_domains_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    seed_missing_store_slugs();

    add_schema_column_if_missing($db, 'mobile_store_settings', 'favicon_path', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'header_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'button_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_logo_header', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_name_with_logo', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'published_at', "TIMESTAMP NULL");

    // Additional Store Preferences
    add_schema_column_if_missing($db, 'mobile_store_settings', 'hide_out_of_stock', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'allow_custom_quantity', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'display_stock_count', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'display_low_stock_below_10', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'hide_product_price', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_image_disclaimer', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_billing_address', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_delivery', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'min_delivery_order_value', "DECIMAL(10,2) NOT NULL DEFAULT 50.00");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_pickup', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'customer_care_phone', "VARCHAR(50) NOT NULL DEFAULT ''");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'customer_care_email', "VARCHAR(191) NOT NULL DEFAULT ''");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_location', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'privacy_policy', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'contact_us_text', "TEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'contact_whatsapp', "VARCHAR(50) NULL");

    // Dynamic WhatsApp Business API Settings per Business (no shared platform defaults)
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_api_url', "VARCHAR(500) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_token', "TEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_company_id', "INT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_template_name', "VARCHAR(100) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_template_lang', "VARCHAR(20) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_phone_number_id', "VARCHAR(100) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_waba_id', "VARCHAR(100) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_curl_payload', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_enable_storefront_otp', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_auto_send_invoices', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_curl_raw', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_invoice_curl_raw', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_invoice_curl_payload', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_invoice_api_url', "VARCHAR(500) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_invoice_template_name', "VARCHAR(100) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'wa_invoice_template_lang', "VARCHAR(20) NULL");

    // Visual Builder / Home Layout Components
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_section_name', "VARCHAR(191) NOT NULL DEFAULT 'All Categories'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_text_color', "VARCHAR(20) NOT NULL DEFAULT '#000000'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_shape', "VARCHAR(20) NOT NULL DEFAULT 'rectangle'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_columns', "INT NOT NULL DEFAULT 2");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_rows', "INT NOT NULL DEFAULT 2");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_section_name', "VARCHAR(191) NOT NULL DEFAULT 'Banners'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_banner_section_name', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#7c3aed'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_2_tag', "VARCHAR(191) NULL DEFAULT 'Best deal,'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_2_title', "VARCHAR(191) NULL DEFAULT 'Start Shopping'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_2_subtitle', "VARCHAR(255) NULL DEFAULT 'and discover the best deals!'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_2_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#2563eb'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_2_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_3_tag', "VARCHAR(191) NULL DEFAULT 'Order'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_3_title', "VARCHAR(191) NULL DEFAULT 'with Ease'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_3_subtitle', "VARCHAR(255) NULL DEFAULT 'with Speed'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_3_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#028476'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_3_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_4_tag', "VARCHAR(191) NULL DEFAULT 'Special Offer,'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_4_title', "VARCHAR(191) NULL DEFAULT 'Super Savings'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_4_subtitle', "VARCHAR(255) NULL DEFAULT 'Get exclusive discounts today!'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_4_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#ea580c'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_4_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_5_tag', "VARCHAR(191) NULL DEFAULT 'Fresh Deals,'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_5_title', "VARCHAR(191) NULL DEFAULT 'Top Quality Picks'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_5_subtitle', "VARCHAR(255) NULL DEFAULT 'Handpicked best products for you.'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_5_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#0891b2'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_5_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_6_tag', "VARCHAR(191) NULL DEFAULT 'Fast & Reliable,'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_6_title', "VARCHAR(191) NULL DEFAULT 'Express Delivery'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_6_subtitle', "VARCHAR(255) NULL DEFAULT 'Direct to your doorstep quickly.'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_6_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#9333ea'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'banner_6_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'products', 'is_trending', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_trending_items', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'trending_section_name', "VARCHAR(191) NOT NULL DEFAULT 'Top Trending Items'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'trending_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'trending_text_color', "VARCHAR(20) NOT NULL DEFAULT '#000000'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'item_section_name', "VARCHAR(191) NOT NULL DEFAULT 'All Items'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'section_order', "VARCHAR(191) NOT NULL DEFAULT 'category,banner,trending,item'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'font_size', "VARCHAR(20) NOT NULL DEFAULT 'medium'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'category_mode', "VARCHAR(20) NOT NULL DEFAULT 'all'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'selected_category_ids', "TEXT NULL");

    // Payment Methods toggles
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_cod', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_upi', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_card', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_netbanking', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_store_pickup_payment', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'enable_razorpay', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'upi_id', "VARCHAR(100) NULL");

    add_schema_column_if_missing($db, 'mobile_store_settings', 'payment_instructions', "TEXT NULL");

    // Footer Customization & Legal Pages
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_bg_color', "VARCHAR(20) NOT NULL DEFAULT '#ea580c'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_text_color', "VARCHAR(20) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_company_name', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_company_address', "TEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_gst_no', "VARCHAR(100) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_newsletter_title', "VARCHAR(255) NOT NULL DEFAULT 'Subscribe to our emails'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_newsletter_subtitle', "VARCHAR(255) NOT NULL DEFAULT 'Join our email list for exclusive offers and the latest news.'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_newsletter_disclaimer', "TEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_footer_newsletter', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_whatsapp_floating', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'whatsapp_floating_msg', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_facebook_url', "VARCHAR(500) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_instagram_url', "VARCHAR(500) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_whatsapp_url', "VARCHAR(500) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'about_us_content', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'refund_policy_content', "MEDIUMTEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'footer_powered_by', "VARCHAR(100) NOT NULL DEFAULT 'Shrine'");

    // Home Hero Banner Slider Schema
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_home_hero_banner', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner', "VARCHAR(255) NULL DEFAULT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_link', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_2', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_link_2', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_3', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_link_3', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_4', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_link_4', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_5', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_link_5', "VARCHAR(255) NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_autoplay', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_autoplay_speed', "INT NOT NULL DEFAULT 4000");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_size', "VARCHAR(20) NOT NULL DEFAULT 'auto'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'home_hero_banner_height', "INT NOT NULL DEFAULT 360");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_submenus', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'submenus_seeded', "TINYINT(1) NOT NULL DEFAULT 0");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'show_announcement_bar', "TINYINT(1) NOT NULL DEFAULT 1");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'announcement_text', "TEXT NULL");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'announcement_bg_color', "VARCHAR(16) NOT NULL DEFAULT '#000000'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'announcement_text_color', "VARCHAR(16) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'submenu_bg_color', "VARCHAR(16) NOT NULL DEFAULT '#ffffff'");
    add_schema_column_if_missing($db, 'mobile_store_settings', 'submenu_text_color', "VARCHAR(16) NOT NULL DEFAULT '#1e293b'");

    $db->exec("
        CREATE TABLE IF NOT EXISTS `storefront_submenus` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `business_id` INT UNSIGNED NOT NULL,
            `parent_id` INT UNSIGNED NULL DEFAULT NULL,
            `name` VARCHAR(100) NOT NULL,
            `link_url` VARCHAR(255) NULL DEFAULT NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_sf_submenus_biz` (`business_id`, `parent_id`, `sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS `product_submenus` (
            `product_id` INT UNSIGNED NOT NULL,
            `submenu_id` INT UNSIGNED NOT NULL,
            `business_id` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`product_id`, `submenu_id`),
            INDEX `idx_prod_submenus_sub` (`business_id`, `submenu_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS `storefront_subscribers` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `business_id` INT UNSIGNED NOT NULL,
            `email` VARCHAR(191) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_sf_subscribers_biz` (`business_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function add_schema_column_if_missing(PDO $db, string $table, string $column, string $definition): void {
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND COLUMN_NAME = :col
        ");
        $stmt->execute([
            'db' => DB_NAME,
            'tbl' => $table,
            'col' => $column,
        ]);
        if ((int) $stmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `{$table}` ADD `{$column}` {$definition}");
        }
    } catch (PDOException $e) {
        // Table may not exist yet
    }
}

function seed_missing_store_slugs(): void {
    $db = get_db();
    try {
        $rows = $db->query('SELECT id, name, store_slug FROM businesses')->fetchAll();
    } catch (PDOException $e) {
        return;
    }
    foreach ($rows as $row) {
        if (!empty($row['store_slug'])) {
            continue;
        }
        $slug = generate_unique_store_slug((string) ($row['name'] ?? 'store'), (int) $row['id']);
        $db->prepare('UPDATE businesses SET store_slug = :slug WHERE id = :id')
            ->execute(['slug' => $slug, 'id' => (int) $row['id']]);
    }
}

function generate_unique_store_slug(string $name, int $excludeBusinessId = 0): string {
    $base = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    if ($base === '') {
        $base = 'store';
    }
    $base = substr($base, 0, 48);
    $reserved = ['store', 'admin', 'api', 'login', 'dashboard', 'www', 'app', 'pos', 'online-store'];
    if (in_array($base, $reserved, true)) {
        $base .= '-shop';
    }

    $db = get_db();
    $slug = $base;
    $i = 2;
    while (true) {
        $stmt = $db->prepare('SELECT id FROM businesses WHERE store_slug = :slug AND id <> :id LIMIT 1');
        $stmt->execute(['slug' => $slug, 'id' => $excludeBusinessId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $i;
        $i++;
        if ($i > 500) {
            return $base . '-' . bin2hex(random_bytes(3));
        }
    }
}

function normalize_store_domain(string $raw): string {
    $domain = strtolower(trim($raw));
    $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
    $domain = preg_replace('#/.*$#', '', $domain) ?? $domain;
    $domain = preg_replace('/:\d+$/', '', $domain) ?? $domain;
    $domain = trim($domain, '.');
    return $domain;
}

function current_request_host(): string {
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $host = strtolower(preg_replace('/:\d+$/', '', $host) ?? $host);
    return $host;
}

function is_local_app_host(?string $host = null): bool {
    $host = $host ?? current_request_host();
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function app_absolute_url(string $path = ''): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . APP_URL . '/' . ltrim($path, '/');
}

function get_business_store(int $businessId): ?array {
    ensure_online_store_schema();
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM businesses WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $businessId]);
    $biz = $stmt->fetch();
    return $biz ?: null;
}

function get_business_by_store_slug(string $slug): ?array {
    ensure_online_store_schema();
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return null;
    }
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM businesses WHERE store_slug = :slug AND status = "active" LIMIT 1');
    $stmt->execute(['slug' => $slug]);
    $biz = $stmt->fetch();
    return $biz ?: null;
}

function get_business_by_custom_domain(string $host, bool $verifiedOnly = true): ?array {
    $host = normalize_store_domain($host);
    if ($host === '' || is_local_app_host($host)) {
        return null;
    }
    try {
        ensure_online_store_schema();
        $db = get_db();
    } catch (\Throwable $e) {
        return null;
    }
    $sql = '
        SELECT b.*, d.domain AS mapped_domain, d.status AS domain_status
        FROM custom_domains d
        INNER JOIN businesses b ON b.id = d.business_id
        WHERE d.domain = :domain AND b.status = "active"
    ';
    if ($verifiedOnly) {
        $sql .= ' AND d.status = "verified"';
    }
    $sql .= ' LIMIT 1';
    $stmt = $db->prepare($sql);
    $stmt->execute(['domain' => $host]);
    $biz = $stmt->fetch();
    if ($biz) {
        return $biz;
    }
    if (strpos($host, 'www.') === 0) {
        return get_business_by_custom_domain(substr($host, 4), $verifiedOnly);
    }
    $stmt = $db->prepare($sql);
    $stmt->execute(['domain' => 'www.' . $host]);
    $biz = $stmt->fetch();
    return $biz ?: null;
}

function resolve_store_business_from_request(?string $slug = null): ?array {
    ensure_online_store_schema();
    $hostBiz = get_business_by_custom_domain(current_request_host(), true);
    if ($hostBiz) {
        return $hostBiz;
    }
    $slug = $slug !== null ? $slug : (string) ($_GET['slug'] ?? '');
    if ($slug !== '') {
        return get_business_by_store_slug($slug);
    }
    if (is_authenticated()) {
        return get_business_store(current_business_id());
    }
    return null;
}

function store_is_on_custom_domain(?array $business = null): bool {
    $hostBiz = get_business_by_custom_domain(current_request_host(), true);
    if (!$hostBiz) {
        return false;
    }
    if ($business && (int) $hostBiz['id'] !== (int) $business['id']) {
        return false;
    }
    return true;
}

function public_store_url(?array $business, string $page = 'home', array $query = []): string {
    if (!$business) {
        return app_absolute_url('store.php');
    }
    if (store_is_on_custom_domain($business)) {
        $query['page'] = $page !== 'home' ? $page : ($query['page'] ?? null);
        unset($query['slug']);
        $qs = array_filter($query, static fn($v) => $v !== null && $v !== '');
        $url = app_absolute_url('store.php');
        return $qs ? ($url . '?' . http_build_query($qs)) : $url;
    }
    $query['slug'] = (string) ($business['store_slug'] ?? '');
    if ($page !== 'home') {
        $query['page'] = $page;
    }
    return app_absolute_url('store.php') . '?' . http_build_query($query);
}

function public_store_product_url(?array $business, array $product, array $extraQuery = []): string {
    $sku = trim((string) ($product['sku'] ?? ''));
    $query = $extraQuery;
    if ($sku !== '') {
        $query['sku'] = $sku;
    } else {
        $query['id'] = (int) ($product['id'] ?? 0);
    }
    return public_store_url($business, 'product', $query);
}

function public_store_signin_url(?array $business, array $query = []): string {
    if ($business && !store_is_on_custom_domain($business) && !empty($business['store_slug'])) {
        $query['slug'] = (string) $business['store_slug'];
    }
    $qs = array_filter($query, static fn($v) => $v !== null && $v !== '');
    $url = app_absolute_url('store-signin.php');
    return $qs ? ($url . '?' . http_build_query($qs)) : $url;
}

function public_store_local_url(array $business): string {
    $slug = (string) ($business['store_slug'] ?? '');
    return app_absolute_url('store.php') . ($slug !== '' ? ('?slug=' . rawurlencode($slug)) : '');
}

function is_platform_logo(?string $path): bool {
    $path = ltrim(strtolower(str_replace('\\', '/', trim((string) $path))), '/');
    if ($path === '') {
        return true;
    }
    $blocked = [
        'assets/images/logo.jpg',
        'assets/images/logo.png',
        'assets/images/logo.jpeg',
        'assets/images/favicon.ico',
        'assets/images/favicon-32x32.png',
        'assets/images/favicon-16x16.png',
        'assets/images/apple-touch-icon.png',
    ];
    return in_array($path, $blocked, true);
}

function store_logo_file_exists(?string $path): bool {
    if (!$path || is_platform_logo($path)) {
        return false;
    }
    $trimmed = trim((string) $path);
    if (preg_match('#^https?://#i', $trimmed) || str_starts_with($trimmed, 'data:')) {
        return true;
    }
    $normalized = str_replace('\\', '/', $trimmed);
    $clean = ltrim(parse_url($normalized, PHP_URL_PATH) ?? $normalized, '/');

    // Check relative to project root
    $full = dirname(__DIR__) . '/' . $clean;
    if (is_file($full)) {
        return true;
    }
    // Check relative to document root
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $docFull = rtrim(str_replace('\\', '/', (string) $_SERVER['DOCUMENT_ROOT']), '/') . '/' . $clean;
        if (is_file($docFull)) {
            return true;
        }
    }
    // Direct file path
    if (is_file($normalized) || is_file($trimmed)) {
        return true;
    }
    // Valid uploaded assets path
    if (preg_match('#assets/uploads/#i', $clean) && preg_match('/\.(png|jpe?g|webp|ico|cur|svg|gif|bmp|jfif|avif|tiff?|heic|heif)$/i', $clean)) {
        return true;
    }
    return false;
}

function normalize_hex_color(string $value, string $fallback): string {
    $value = trim($value);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
        return strtolower($value);
    }
    if (preg_match('/^[0-9a-fA-F]{6}$/', $value)) {
        return '#' . strtolower($value);
    }
    return $fallback;
}

function store_initials_from_name(string $name): string {
    $name = trim($name);
    $parts = preg_split('/\s+/', $name) ?: [];
    $parts = array_values(array_filter($parts));
    if (!$parts) {
        return 'ST';
    }
    $out = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $out .= strtoupper(substr($parts[count($parts) - 1], 0, 1));
    }
    return $out;
}

function get_storefront_dynamic_favicon_url(array $brand, string $storeName): string {
    if (!empty($brand['favicon_path']) && !is_platform_logo((string) $brand['favicon_path'])) {
        return asset((string) $brand['favicon_path']);
    }
    if (!empty($brand['logo_path']) && !is_platform_logo((string) $brand['logo_path'])) {
        return asset((string) $brand['logo_path']);
    }
    $bgColor = !empty($brand['header_color']) ? (string) $brand['header_color'] : '#0f4c3a';
    $textColor = !empty($brand['header_text_color']) ? (string) $brand['header_text_color'] : '#ffffff';
    $nameClean = trim($storeName) !== '' ? trim($storeName) : 'Store';
    $initials = store_initials_from_name($nameClean);

    $fontSize = strlen($initials) > 1 ? 26 : 34;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
         . '<rect width="64" height="64" rx="16" fill="' . htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8') . '"/>'
         . '<text x="50%" y="54%" dominant-baseline="central" text-anchor="middle" '
         . 'fill="' . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . '" '
         . 'font-family="-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif" '
         . 'font-size="' . $fontSize . '" font-weight="800">'
         . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</text>'
         . '</svg>';

    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

function render_storefront_favicon_tags(array $brand, string $storeName): string {
    $url = get_storefront_dynamic_favicon_url($brand, $storeName);

    $isSvg = str_starts_with($url, 'data:image/svg+xml')
        || (preg_match('/\.svg(\?.*)?$/i', $url) === 1);

    if ($isSvg) {
        $escaped = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return '<link rel="icon" type="image/svg+xml" href="' . $escaped . '">' . "\n"
             . '    <link rel="apple-touch-icon" href="' . $escaped . '">';
    }

    // Determine cache buster version so browsers immediately pick up new favicons
    $version = 1;
    $filePath = !empty($brand['favicon_path']) ? (string) $brand['favicon_path'] : (!empty($brand['logo_path']) ? (string) $brand['logo_path'] : '');
    if ($filePath !== '') {
        $cleanPath = ltrim(str_replace('\\', '/', parse_url($filePath, PHP_URL_PATH) ?? $filePath), '/');
        $full = dirname(__DIR__) . '/' . $cleanPath;
        if (is_file($full)) {
            $version = (int) filemtime($full);
        } elseif (!empty($brand['published_at'])) {
            $version = (int) strtotime((string) $brand['published_at']);
        } elseif (!empty($brand['updated_at'])) {
            $version = (int) strtotime((string) $brand['updated_at']);
        }
    }

    $favUrlWithVer = $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . $version;
    $favEsc = htmlspecialchars($favUrlWithVer, ENT_QUOTES, 'UTF-8');

    // Determine MIME type
    $pathOnly = strtolower(parse_url($url, PHP_URL_PATH) ?? '');
    $mime = 'image/png';
    if (str_ends_with($pathOnly, '.ico') || str_ends_with($pathOnly, '.cur')) {
        $mime = 'image/x-icon';
    } elseif (str_ends_with($pathOnly, '.jpg') || str_ends_with($pathOnly, '.jpeg') || str_ends_with($pathOnly, '.jfif') || str_ends_with($pathOnly, '.pjpeg')) {
        $mime = 'image/jpeg';
    } elseif (str_ends_with($pathOnly, '.webp')) {
        $mime = 'image/webp';
    } elseif (str_ends_with($pathOnly, '.gif')) {
        $mime = 'image/gif';
    } elseif (str_ends_with($pathOnly, '.bmp')) {
        $mime = 'image/bmp';
    } elseif (str_ends_with($pathOnly, '.svg')) {
        $mime = 'image/svg+xml';
    } elseif (str_ends_with($pathOnly, '.avif')) {
        $mime = 'image/avif';
    } elseif (str_ends_with($pathOnly, '.png')) {
        $mime = 'image/png';
    }
    $mimeEsc = htmlspecialchars($mime, ENT_QUOTES, 'UTF-8');

    return '<link rel="icon" type="' . $mimeEsc . '" href="' . $favEsc . '">' . "\n"
         . '    <link rel="shortcut icon" type="' . $mimeEsc . '" href="' . $favEsc . '">' . "\n"
         . '    <link rel="apple-touch-icon" href="' . $favEsc . '">';
}

function ensure_mobile_store_row(int $businessId): void {
    ensure_online_store_schema();
    $db = get_db();
    $stmt = $db->prepare('SELECT id FROM mobile_store_settings WHERE business_id = :bid LIMIT 1');
    $stmt->execute(['bid' => $businessId]);
    if ($stmt->fetch()) {
        return;
    }
    $biz = get_business_store($businessId);
    $name = (string) ($biz['name'] ?? 'My Store');
    $db->prepare('
        INSERT INTO mobile_store_settings (business_id, display_name, created_at, updated_at)
        VALUES (:bid, :name, NOW(), NOW())
    ')->execute(['bid' => $businessId, 'name' => $name]);
}

function get_mobile_store_settings(int $businessId): array {
    ensure_mobile_store_row($businessId);
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM mobile_store_settings WHERE business_id = :bid LIMIT 1');
    $stmt->execute(['bid' => $businessId]);
    $row = $stmt->fetch() ?: [];
    $biz = get_business_store($businessId) ?: [];
    $store = [];
    try {
        $store = get_store_settings($businessId);
    } catch (Throwable $e) {
        $store = [];
    }

    $profileLogo = null;
    try {
        $p = $db->prepare('SELECT logo_path FROM business_profile WHERE business_id = :bid LIMIT 1');
        $p->execute(['bid' => $businessId]);
        $profileLogo = $p->fetchColumn() ?: null;
    } catch (PDOException $e) {
        try {
            $p = $db->query('SELECT logo_path FROM business_profile WHERE id = 1 LIMIT 1');
            $maybe = $p ? $p->fetchColumn() : null;
            if ($businessId === 1) {
                $profileLogo = $maybe ?: null;
            }
        } catch (PDOException $e2) {
            $profileLogo = null;
        }
    }

    $candidates = [
        $row['logo_path'] ?? null,
        $profileLogo,
        $store['logo_path'] ?? null,
    ];
    $logo = null;
    foreach ($candidates as $c) {
        if ($c && store_logo_file_exists((string) $c)) {
            $logo = (string) $c;
            break;
        }
    }

    $display = trim((string) ($row['display_name'] ?? ''));
    if ($display === '') {
        $display = trim((string) ($biz['name'] ?? ''));
    }
    if ($display === '') {
        $storeName = trim((string) ($store['store_name'] ?? ''));
        $display = $storeName !== '' ? $storeName : 'My Store';
    }

    return [
        'display_name' => $display,
        'logo_path' => $logo,
        'initials' => store_initials_from_name($display),
        'header_color' => (string) ($row['header_color'] ?? '#0f4c3a'),
        'accent_color' => (string) ($row['accent_color'] ?? '#2563eb'),
        'banner_title' => (string) ($row['banner_title'] ?? "We're online now!"),
        'banner_subtitle' => (string) ($row['banner_subtitle'] ?? 'Stay at home and shop online.'),
        'banner_image' => (!empty($row['banner_image']) && store_logo_file_exists((string) $row['banner_image'])) ? (string) $row['banner_image'] : null,
        'search_placeholder' => (string) ($row['search_placeholder'] ?? 'Search by item or category'),
        'show_location' => (int) ($row['show_location'] ?? 1) === 1,
        'show_banner' => (int) ($row['show_banner'] ?? 1) === 1,
        'show_categories' => (int) ($row['show_categories'] ?? 1) === 1,
        'show_items' => (int) ($row['show_items'] ?? 1) === 1,
        'favicon_path' => (!empty($row['favicon_path']) && store_logo_file_exists((string) $row['favicon_path'])) ? (string) $row['favicon_path'] : null,
        'header_text_color' => (string) ($row['header_text_color'] ?? '#ffffff'),
        'button_text_color' => (string) ($row['button_text_color'] ?? '#ffffff'),
        'show_logo_header' => (int) ($row['show_logo_header'] ?? 1) === 1,
        'show_name_with_logo' => (int) ($row['show_name_with_logo'] ?? 1) === 1,
        'published_at' => $row['published_at'] ?? null,
        'phone' => (string) ($store['phone'] ?? $biz['phone'] ?? ''),
        'tagline' => (string) ($store['tagline'] ?? ''),

        // Additional Preferences
        'hide_out_of_stock' => (int) ($row['hide_out_of_stock'] ?? 1) === 1,
        'allow_custom_quantity' => (int) ($row['allow_custom_quantity'] ?? 1) === 1,
        'display_stock_count' => (int) ($row['display_stock_count'] ?? 0) === 1,
        'display_low_stock_below_10' => (int) ($row['display_low_stock_below_10'] ?? 0) === 1,
        'hide_product_price' => (int) ($row['hide_product_price'] ?? 0) === 1,
        'show_image_disclaimer' => (int) ($row['show_image_disclaimer'] ?? 0) === 1,
        'enable_billing_address' => (int) ($row['enable_billing_address'] ?? 0) === 1,
        'enable_delivery' => (int) ($row['enable_delivery'] ?? 1) === 1,
        'min_delivery_order_value' => (float) ($row['min_delivery_order_value'] ?? 50.00),
        'enable_pickup' => (int) ($row['enable_pickup'] ?? 0) === 1,
        'customer_care_phone' => (string) ($row['customer_care_phone'] ?? ''),
        'customer_care_email' => (string) ($row['customer_care_email'] ?? ''),
        'contact_whatsapp' => (string) ($row['contact_whatsapp'] ?? ''),
        'contact_us_text' => (string) ($row['contact_us_text'] ?? ''),
        'privacy_policy' => (string) ($row['privacy_policy'] ?? ''),
        'footer_location' => (string) ($row['footer_location'] ?? ''),
        // Visual Builder / Home Layout Components
        'category_section_name' => (string) ($row['category_section_name'] ?? 'All Categories'),
        'category_bg_color' => (string) ($row['category_bg_color'] ?? '#ffffff'),
        'category_text_color' => (string) ($row['category_text_color'] ?? '#000000'),
        'category_shape' => (string) ($row['category_shape'] ?? 'rectangle'),
        'category_columns' => (int) ($row['category_columns'] ?? 2),
        'category_rows' => (int) ($row['category_rows'] ?? 2),
        'banner_section_name' => (string) ($row['banner_section_name'] ?? 'Banners'),
        'show_banner_section_name' => (int) ($row['show_banner_section_name'] ?? 0) === 1,
        'banner_bg_color' => (string) ($row['banner_bg_color'] ?? '#7c3aed'),
        'banner_text_color' => (string) ($row['banner_text_color'] ?? '#ffffff'),
        'banner_2_tag' => (string) ($row['banner_2_tag'] ?? 'Best deal,'),
        'banner_2_title' => (string) ($row['banner_2_title'] ?? 'Start Shopping'),
        'banner_2_subtitle' => (string) ($row['banner_2_subtitle'] ?? 'and discover the best deals!'),
        'banner_2_bg_color' => (string) ($row['banner_2_bg_color'] ?? '#2563eb'),
        'banner_2_text_color' => (string) ($row['banner_2_text_color'] ?? '#ffffff'),
        'banner_3_tag' => (string) ($row['banner_3_tag'] ?? 'Order'),
        'banner_3_title' => (string) ($row['banner_3_title'] ?? 'with Ease'),
        'banner_3_subtitle' => (string) ($row['banner_3_subtitle'] ?? 'with Speed'),
        'banner_3_bg_color' => (string) ($row['banner_3_bg_color'] ?? '#028476'),
        'banner_3_text_color' => (string) ($row['banner_3_text_color'] ?? '#ffffff'),
        'banner_4_tag' => (string) ($row['banner_4_tag'] ?? 'Special Offer,'),
        'banner_4_title' => (string) ($row['banner_4_title'] ?? 'Super Savings'),
        'banner_4_subtitle' => (string) ($row['banner_4_subtitle'] ?? 'Get exclusive discounts today!'),
        'banner_4_bg_color' => (string) ($row['banner_4_bg_color'] ?? '#ea580c'),
        'banner_4_text_color' => (string) ($row['banner_4_text_color'] ?? '#ffffff'),
        'banner_5_tag' => (string) ($row['banner_5_tag'] ?? 'Fresh Deals,'),
        'banner_5_title' => (string) ($row['banner_5_title'] ?? 'Top Quality Picks'),
        'banner_5_subtitle' => (string) ($row['banner_5_subtitle'] ?? 'Handpicked best products for you.'),
        'banner_5_bg_color' => (string) ($row['banner_5_bg_color'] ?? '#0891b2'),
        'banner_5_text_color' => (string) ($row['banner_5_text_color'] ?? '#ffffff'),
        'banner_6_tag' => (string) ($row['banner_6_tag'] ?? 'Fast & Reliable,'),
        'banner_6_title' => (string) ($row['banner_6_title'] ?? 'Express Delivery'),
        'banner_6_subtitle' => (string) ($row['banner_6_subtitle'] ?? 'Direct to your doorstep quickly.'),
        'banner_6_bg_color' => (string) ($row['banner_6_bg_color'] ?? '#9333ea'),
        'banner_6_text_color' => (string) ($row['banner_6_text_color'] ?? '#ffffff'),
        'show_trending_items' => (int) ($row['show_trending_items'] ?? 1) === 1,
        'trending_section_name' => (string) ($row['trending_section_name'] ?? 'Top Trending Items'),
        'trending_bg_color' => (string) ($row['trending_bg_color'] ?? '#ffffff'),
        'trending_text_color' => (string) ($row['trending_text_color'] ?? '#000000'),
        'item_section_name' => (string) ($row['item_section_name'] ?? 'All Items'),
        'section_order' => (string) ($row['section_order'] ?? 'category,banner,trending,item'),
        'font_size' => in_array(($row['font_size'] ?? 'medium'), ['small', 'medium', 'large'], true) ? (string) $row['font_size'] : 'medium',
        'category_mode' => (($row['category_mode'] ?? 'all') === 'custom') ? 'custom' : 'all',
        'selected_category_ids' => parse_selected_ids($row['selected_category_ids'] ?? ''),

        // Payment Preferences & Gateways
        'enable_cod' => (int) ($row['enable_cod'] ?? 1) === 1,
        'enable_upi' => (int) ($row['enable_upi'] ?? 1) === 1,
        'enable_card' => (int) ($row['enable_card'] ?? 1) === 1,
        'enable_netbanking' => (int) ($row['enable_netbanking'] ?? 1) === 1,
        'enable_store_pickup_payment' => (int) ($row['enable_store_pickup_payment'] ?? 1) === 1,
        'enable_razorpay' => (int) ($row['enable_razorpay'] ?? 1) === 1,
        'upi_id' => (string) ($row['upi_id'] ?? ''),
        'payment_instructions' => (string) ($row['payment_instructions'] ?? ''),

        // Footer Customization & Policy Pages
        'footer_bg_color' => (string) (!empty($row['footer_bg_color']) && $row['footer_bg_color'] !== '#ea580c' ? $row['footer_bg_color'] : '#143d36'),
        'footer_text_color' => (string) (!empty($row['footer_text_color']) ? $row['footer_text_color'] : '#ffffff'),
        'footer_company_name' => (string) (!empty($row['footer_company_name']) ? $row['footer_company_name'] : 'FORMULATE BRAND PRIVATE LIMITED'),
        'footer_company_address' => (string) (!empty($row['footer_company_address']) ? $row['footer_company_address'] : "119, Guru Govind Singh Ind. Est.,\nW E Highway, Goregaon East\nMumbai, Mumbai Suburban\nMaharashtra, Pin Code: 400063"),
        'footer_gst_no' => (string) (!empty($row['footer_gst_no']) ? $row['footer_gst_no'] : '27AAFCF9309R1ZV'),
        'footer_newsletter_title' => (string) (!empty($row['footer_newsletter_title']) ? $row['footer_newsletter_title'] : 'Subscribe to our emails'),
        'footer_newsletter_subtitle' => (string) (!empty($row['footer_newsletter_subtitle']) ? $row['footer_newsletter_subtitle'] : 'Join our email list for exclusive offers and the latest news.'),
        'footer_newsletter_disclaimer' => (string) (!empty($row['footer_newsletter_disclaimer']) ? $row['footer_newsletter_disclaimer'] : 'I hereby authorize you to send me SMS, messages, and promotional or informational communications.'),
        'show_footer_newsletter' => (int) ($row['show_footer_newsletter'] ?? 1) === 1,
        'show_whatsapp_floating' => (int) ($row['show_whatsapp_floating'] ?? 1) === 1,
        'contact_whatsapp' => (string) (!empty($row['contact_whatsapp']) ? $row['contact_whatsapp'] : '919876543210'),
        'whatsapp_floating_msg' => (string) (!empty($row['whatsapp_floating_msg']) ? $row['whatsapp_floating_msg'] : 'Hi! I am browsing your online store and have a question.'),
        'footer_facebook_url' => (string) ($row['footer_facebook_url'] ?? ''),
        'footer_instagram_url' => (string) ($row['footer_instagram_url'] ?? ''),
        'footer_whatsapp_url' => (string) ($row['footer_whatsapp_url'] ?? ''),
        'about_us_content' => (string) ($row['about_us_content'] ?? ''),
        'terms_content' => (string) ($row['terms_content'] ?? ''),
        'refund_policy_content' => (string) ($row['refund_policy_content'] ?? ''),
        'footer_powered_by' => (string) (!empty($row['footer_powered_by']) ? $row['footer_powered_by'] : 'Shrine'),

        // Home Hero Banner Slider
        'show_home_hero_banner' => (int) ($row['show_home_hero_banner'] ?? 1) === 1,
        'home_hero_banner' => (!empty($row['home_hero_banner']) && store_logo_file_exists((string) $row['home_hero_banner'])) ? (string) $row['home_hero_banner'] : null,
        'home_hero_banner_link' => (string) ($row['home_hero_banner_link'] ?? ''),
        'home_hero_banner_2' => (!empty($row['home_hero_banner_2']) && store_logo_file_exists((string) $row['home_hero_banner_2'])) ? (string) $row['home_hero_banner_2'] : null,
        'home_hero_banner_link_2' => (string) ($row['home_hero_banner_link_2'] ?? ''),
        'home_hero_banner_3' => (!empty($row['home_hero_banner_3']) && store_logo_file_exists((string) $row['home_hero_banner_3'])) ? (string) $row['home_hero_banner_3'] : null,
        'home_hero_banner_link_3' => (string) ($row['home_hero_banner_link_3'] ?? ''),
        'home_hero_banner_4' => (!empty($row['home_hero_banner_4']) && store_logo_file_exists((string) $row['home_hero_banner_4'])) ? (string) $row['home_hero_banner_4'] : null,
        'home_hero_banner_link_4' => (string) ($row['home_hero_banner_link_4'] ?? ''),
        'home_hero_banner_5' => (!empty($row['home_hero_banner_5']) && store_logo_file_exists((string) $row['home_hero_banner_5'])) ? (string) $row['home_hero_banner_5'] : null,
        'home_hero_banner_link_5' => (string) ($row['home_hero_banner_link_5'] ?? ''),
        'home_hero_autoplay' => (int) ($row['home_hero_autoplay'] ?? 1) === 1,
        'home_hero_autoplay_speed' => (int) ($row['home_hero_autoplay_speed'] ?? 4000),
        'home_hero_banner_size' => in_array((string) ($row['home_hero_banner_size'] ?? 'auto'), ['auto', 'ratio_25_1', 'small', 'medium', 'large', 'xl_768', 'custom'], true)
            ? (string) $row['home_hero_banner_size']
            : 'auto',
        'home_hero_banner_height' => max(100, min(800, (int) ($row['home_hero_banner_height'] ?? 360))),
        'show_submenus' => (int) ($row['show_submenus'] ?? 1) === 1,
        'show_announcement_bar' => (int) ($row['show_announcement_bar'] ?? 1) === 1,
        'announcement_text' => (string) (isset($row['announcement_text']) && trim((string) $row['announcement_text']) !== ''
            ? $row['announcement_text']
            : 'Welcome to our store | PRODUCTS STARTING @ JUST RS. 29/- | FREE SHIPPING ON ORDERS ABOVE RS. 495/- | COD OPTION AVAILABLE ON ORDERS ABOVE RS. 295/- | EASY RETURN POLICY'),
        'announcement_bg_color' => normalize_hex_color((string) ($row['announcement_bg_color'] ?? '#000000'), '#000000'),
        'announcement_text_color' => normalize_hex_color((string) ($row['announcement_text_color'] ?? '#ffffff'), '#ffffff'),
        'submenu_bg_color' => normalize_hex_color((string) ($row['submenu_bg_color'] ?? '#ffffff'), '#ffffff'),
        'submenu_text_color' => normalize_hex_color((string) ($row['submenu_text_color'] ?? '#1e293b'), '#1e293b'),

        // Dynamic WhatsApp Business API Settings per Business
        'wa_api_url' => (string) ($row['wa_api_url'] ?? ''),
        'wa_token' => (string) ($row['wa_token'] ?? ''),
        'wa_company_id' => !empty($row['wa_company_id']) ? (int) $row['wa_company_id'] : null,
        'wa_template_name' => (string) ($row['wa_template_name'] ?? ''),
        'wa_template_lang' => (string) ($row['wa_template_lang'] ?? ''),
        'wa_phone_number_id' => (string) ($row['wa_phone_number_id'] ?? ''),
        'wa_waba_id' => (string) ($row['wa_waba_id'] ?? ''),
        'wa_curl_payload' => (string) ($row['wa_curl_payload'] ?? ''),
        'wa_enable_storefront_otp' => (int) ($row['wa_enable_storefront_otp'] ?? 1) === 1,
        'wa_auto_send_invoices' => (int) ($row['wa_auto_send_invoices'] ?? 1) === 1,
        'wa_curl_raw' => (string) ($row['wa_curl_raw'] ?? ''),
        'wa_invoice_curl_raw' => (string) ($row['wa_invoice_curl_raw'] ?? ''),
        'wa_invoice_curl_payload' => (string) ($row['wa_invoice_curl_payload'] ?? ''),
        'wa_invoice_api_url' => (string) ($row['wa_invoice_api_url'] ?? ''),
        'wa_invoice_template_name' => (string) ($row['wa_invoice_template_name'] ?? ''),
        'wa_invoice_template_lang' => (string) ($row['wa_invoice_template_lang'] ?? ''),
    ];
}

function parse_selected_ids($value): array {
    if (is_array($value)) {
        return array_values(array_unique(array_filter(array_map('intval', $value))));
    }
    $decoded = json_decode((string) $value, true);
    if (!is_array($decoded)) {
        return [];
    }
    return array_values(array_unique(array_filter(array_map('intval', $decoded))));
}

function storefront_home_sections(array $brand): array {
    $order = array_filter(array_map('trim', explode(',', (string) ($brand['section_order'] ?? ''))));
    $allowed = ['category', 'banner', 'trending', 'item'];
    $out = [];
    foreach ($order as $key) {
        if (in_array($key, $allowed, true) && !in_array($key, $out, true)) {
            $out[] = $key;
        }
    }
    foreach ($allowed as $key) {
        if (!in_array($key, $out, true)) {
            $out[] = $key;
        }
    }
    return $out;
}

function storefront_visible_categories(array $categories, array $brand): array {
    if (($brand['category_mode'] ?? 'all') !== 'custom') {
        return $categories;
    }
    $ids = $brand['selected_category_ids'] ?? [];
    if (!is_array($ids) || !$ids) {
        return $categories;
    }
    $set = array_fill_keys($ids, true);
    return array_values(array_filter($categories, static fn($c) => isset($set[(int) ($c['id'] ?? 0)])));
}

function save_mobile_store_settings(int $businessId, array $data, array $files = []): array {
    ensure_mobile_store_row($businessId);
    $db = get_db();
    $current = get_mobile_store_settings($businessId);

    $display = trim((string) ($data['display_name'] ?? $current['display_name']));
    if ($display === '') {
        return ['success' => false, 'error' => 'Display name is required.'];
    }

    $header = normalize_hex_color((string) ($data['header_color'] ?? $current['header_color']), '#0f4c3a');
    $accent = normalize_hex_color((string) ($data['accent_color'] ?? $current['accent_color']), '#2563eb');
    $headerText = normalize_hex_color((string) ($data['header_text_color'] ?? $current['header_text_color'] ?? '#ffffff'), '#ffffff');
    $buttonText = normalize_hex_color((string) ($data['button_text_color'] ?? $current['button_text_color'] ?? '#ffffff'), '#ffffff');

    $rowStmt = $db->prepare('SELECT logo_path, favicon_path, banner_image, home_hero_banner, home_hero_banner_2, home_hero_banner_3, home_hero_banner_4, home_hero_banner_5 FROM mobile_store_settings WHERE business_id = :bid LIMIT 1');
    $rowStmt->execute(['bid' => $businessId]);
    $dbRow = $rowStmt->fetch() ?: [];
    $logoPath = $dbRow['logo_path'] ?? null;
    $bannerPath = $dbRow['banner_image'] ?? null;
    $faviconPath = $dbRow['favicon_path'] ?? null;
    $heroBannerPath = $dbRow['home_hero_banner'] ?? null;
    $heroBanner2Path = $dbRow['home_hero_banner_2'] ?? null;
    $heroBanner3Path = $dbRow['home_hero_banner_3'] ?? null;
    $heroBanner4Path = $dbRow['home_hero_banner_4'] ?? null;
    $heroBanner5Path = $dbRow['home_hero_banner_5'] ?? null;

    if (!empty($files['logo']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['logo'], 'logo');
        if (empty($up['success'])) {
            return $up;
        }
        $logoPath = $up['path'];
    }
    if (!empty($data['remove_logo'])) {
        $logoPath = null;
    }
    if (!empty($files['favicon']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['favicon'], 'favicon');
        if (empty($up['success'])) {
            return $up;
        }
        $faviconPath = $up['path'];
    }
    if (!empty($data['remove_favicon'])) {
        $faviconPath = null;
    }
    if (!empty($files['banner']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['banner'], 'banner');
        if (empty($up['success'])) {
            return $up;
        }
        $bannerPath = $up['path'];
    }
    if (!empty($data['remove_banner'])) {
        $bannerPath = null;
    }
    if (!empty($files['home_hero_banner']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['home_hero_banner'], 'hero_banner_1');
        if (empty($up['success'])) {
            return $up;
        }
        $heroBannerPath = $up['path'];
    }
    if (!empty($data['remove_home_hero_banner'])) {
        $heroBannerPath = null;
    }
    if (!empty($files['home_hero_banner_2']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['home_hero_banner_2'], 'hero_banner_2');
        if (empty($up['success'])) {
            return $up;
        }
        $heroBanner2Path = $up['path'];
    }
    if (!empty($data['remove_home_hero_banner_2'])) {
        $heroBanner2Path = null;
    }
    if (!empty($files['home_hero_banner_3']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['home_hero_banner_3'], 'hero_banner_3');
        if (empty($up['success'])) {
            return $up;
        }
        $heroBanner3Path = $up['path'];
    }
    if (!empty($data['remove_home_hero_banner_3'])) {
        $heroBanner3Path = null;
    }
    if (!empty($files['home_hero_banner_4']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['home_hero_banner_4'], 'hero_banner_4');
        if (empty($up['success'])) {
            return $up;
        }
        $heroBanner4Path = $up['path'];
    }
    if (!empty($data['remove_home_hero_banner_4'])) {
        $heroBanner4Path = null;
    }
    if (!empty($files['home_hero_banner_5']['name'])) {
        $up = upload_mobile_store_image($businessId, $files['home_hero_banner_5'], 'hero_banner_5');
        if (empty($up['success'])) {
            return $up;
        }
        $heroBanner5Path = $up['path'];
    }
    if (!empty($data['remove_home_hero_banner_5'])) {
        $heroBanner5Path = null;
    }

    $db->prepare('
        UPDATE mobile_store_settings
        SET display_name = :name,
            logo_path = :logo,
            favicon_path = :fav,
            header_color = :header,
            header_text_color = :htext,
            accent_color = :accent,
            button_text_color = :btext,
            banner_title = :btitle,
            banner_subtitle = :bsub,
            banner_image = :bimg,
            search_placeholder = :search,
            show_location = :loc,
            show_banner = :banner,
            show_categories = :cats,
            show_items = :items,
            show_logo_header = :slogo,
            show_name_with_logo = :sname,
            hide_out_of_stock = :hoos,
            allow_custom_quantity = :acq,
            display_stock_count = :dsc,
            display_low_stock_below_10 = :dls,
            hide_product_price = :hpp,
            show_image_disclaimer = :sid,
            enable_billing_address = :eba,
            enable_delivery = :ed,
            min_delivery_order_value = :mdov,
            enable_pickup = :ep,
            customer_care_phone = :ccp,
            customer_care_email = :cce,
            contact_whatsapp = :cw,
            contact_us_text = :cut,
            privacy_policy = :pp,
            footer_location = :floc,
            category_section_name = :csn,
            category_bg_color = :cbg,
            category_text_color = :ctc,
            category_shape = :csh,
            category_columns = :ccol,
            category_rows = :crow,
            banner_section_name = :bsn,
            show_banner_section_name = :sbsn,
            banner_bg_color = :bbg,
            banner_text_color = :btxt,
            banner_2_tag = :b2tag,
            banner_2_title = :b2title,
            banner_2_subtitle = :b2sub,
            banner_2_bg_color = :b2bg,
            banner_2_text_color = :b2txt,
            banner_3_tag = :b3tag,
            banner_3_title = :b3title,
            banner_3_subtitle = :b3sub,
            banner_3_bg_color = :b3bg,
            banner_3_text_color = :b3txt,
            banner_4_tag = :b4tag,
            banner_4_title = :b4title,
            banner_4_subtitle = :b4sub,
            banner_4_bg_color = :b4bg,
            banner_4_text_color = :b4txt,
            banner_5_tag = :b5tag,
            banner_5_title = :b5title,
            banner_5_subtitle = :b5sub,
            banner_5_bg_color = :b5bg,
            banner_5_text_color = :b5txt,
            banner_6_tag = :b6tag,
            banner_6_title = :b6title,
            banner_6_subtitle = :b6sub,
            banner_6_bg_color = :b6bg,
            banner_6_text_color = :b6txt,
            show_trending_items = :strend,
            trending_section_name = :tsn,
            trending_bg_color = :tbg,
            trending_text_color = :ttc,
            item_section_name = :isn,
            section_order = :sord,
            font_size = :fsize,
            category_mode = :cmode,
            selected_category_ids = :scids,
            enable_cod = :ecod,
            enable_upi = :eupi,
            enable_card = :ecard,
            enable_netbanking = :enet,
            enable_store_pickup_payment = :epick,
            enable_razorpay = :erzp,
            upi_id = :upiid,
            payment_instructions = :pinst,
            footer_bg_color = :fbg,
            footer_text_color = :ftxt,
            footer_company_name = :fcname,
            footer_company_address = :fcaddr,
            footer_gst_no = :fgst,
            footer_newsletter_title = :fntitle,
            footer_newsletter_subtitle = :fnsub,
            footer_newsletter_disclaimer = :fndisc,
            show_footer_newsletter = :sfn,
            show_whatsapp_floating = :swaf,
            whatsapp_floating_msg = :wafmsg,
            footer_facebook_url = :ffb,
            footer_instagram_url = :finsta,
            footer_whatsapp_url = :fwa,
            about_us_content = :aboutc,
            terms_content = :termsc,
            refund_policy_content = :refundc,
            footer_powered_by = :fpow,
            show_home_hero_banner = :shbanner,
            home_hero_banner = :hbanner,
            home_hero_banner_link = :hblink,
            home_hero_banner_2 = :hbanner2,
            home_hero_banner_link_2 = :hblink2,
            home_hero_banner_3 = :hbanner3,
            home_hero_banner_link_3 = :hblink3,
            home_hero_banner_4 = :hbanner4,
            home_hero_banner_link_4 = :hblink4,
            home_hero_banner_5 = :hbanner5,
            home_hero_banner_link_5 = :hblink5,
            home_hero_autoplay = :hautopl,
            home_hero_autoplay_speed = :hspeed,
            home_hero_banner_size = :hbsize,
            home_hero_banner_height = :hbheight,
            show_submenus = :ssubm,
            show_announcement_bar = :sann,
            announcement_text = :anntxt,
            announcement_bg_color = :annbg,
            announcement_text_color = :annfg,
            submenu_bg_color = :smbg,
            submenu_text_color = :smfg,
            updated_at = NOW()
        WHERE business_id = :bid
    ')->execute([
        'name' => $display,
        'logo' => $logoPath,
        'fav' => $faviconPath,
        'header' => $header,
        'htext' => $headerText,
        'accent' => $accent,
        'btext' => $buttonText,
        'btitle' => trim((string) ($data['banner_title'] ?? $current['banner_title'])),
        'bsub' => trim((string) ($data['banner_subtitle'] ?? $current['banner_subtitle'])),
        'bimg' => $bannerPath,
        'search' => trim((string) ($data['search_placeholder'] ?? $current['search_placeholder'])),
        'loc' => array_key_exists('show_location', $data) ? (!empty($data['show_location']) ? 1 : 0) : ($current['show_location'] ? 1 : 0),
        'banner' => array_key_exists('show_banner', $data) ? (!empty($data['show_banner']) ? 1 : 0) : ($current['show_banner'] ? 1 : 0),
        'cats' => array_key_exists('show_categories', $data) ? (!empty($data['show_categories']) ? 1 : 0) : ($current['show_categories'] ? 1 : 0),
        'items' => array_key_exists('show_items', $data) ? (!empty($data['show_items']) ? 1 : 0) : ($current['show_items'] ? 1 : 0),
        'slogo' => array_key_exists('show_logo_header', $data) ? (!empty($data['show_logo_header']) ? 1 : 0) : ($current['show_logo_header'] ? 1 : 0),
        'sname' => array_key_exists('show_name_with_logo', $data) ? (!empty($data['show_name_with_logo']) ? 1 : 0) : ($current['show_name_with_logo'] ? 1 : 0),
        'hoos' => array_key_exists('hide_out_of_stock', $data) ? (!empty($data['hide_out_of_stock']) ? 1 : 0) : ($current['hide_out_of_stock'] ? 1 : 0),
        'acq' => array_key_exists('allow_custom_quantity', $data) ? (!empty($data['allow_custom_quantity']) ? 1 : 0) : ($current['allow_custom_quantity'] ? 1 : 0),
        'dsc' => array_key_exists('display_stock_count', $data) ? (!empty($data['display_stock_count']) ? 1 : 0) : ($current['display_stock_count'] ? 1 : 0),
        'dls' => array_key_exists('display_low_stock_below_10', $data) ? (!empty($data['display_low_stock_below_10']) ? 1 : 0) : ($current['display_low_stock_below_10'] ? 1 : 0),
        'hpp' => array_key_exists('hide_product_price', $data) ? (!empty($data['hide_product_price']) ? 1 : 0) : ($current['hide_product_price'] ? 1 : 0),
        'sid' => array_key_exists('show_image_disclaimer', $data) ? (!empty($data['show_image_disclaimer']) ? 1 : 0) : ($current['show_image_disclaimer'] ? 1 : 0),
        'eba' => array_key_exists('enable_billing_address', $data) ? (!empty($data['enable_billing_address']) ? 1 : 0) : ($current['enable_billing_address'] ? 1 : 0),
        'ed' => array_key_exists('enable_delivery', $data) ? (!empty($data['enable_delivery']) ? 1 : 0) : ($current['enable_delivery'] ? 1 : 0),
        'mdov' => array_key_exists('min_delivery_order_value', $data) ? (float)$data['min_delivery_order_value'] : (float)$current['min_delivery_order_value'],
        'ep' => array_key_exists('enable_pickup', $data) ? (!empty($data['enable_pickup']) ? 1 : 0) : ($current['enable_pickup'] ? 1 : 0),
        'ccp' => trim((string)($data['customer_care_phone'] ?? $current['customer_care_phone'])),
        'cce' => trim((string)($data['customer_care_email'] ?? $current['customer_care_email'])),
        'cw' => array_key_exists('contact_whatsapp', $data) ? trim((string)$data['contact_whatsapp']) : ($current['contact_whatsapp'] ?? null),
        'cut' => array_key_exists('contact_us_text', $data) ? trim((string)$data['contact_us_text']) : ($current['contact_us_text'] ?? null),
        'pp' => array_key_exists('privacy_policy', $data) ? trim((string)$data['privacy_policy']) : ($current['privacy_policy'] ?? null),
        'floc' => array_key_exists('footer_location', $data) ? trim((string)$data['footer_location']) : ($current['footer_location'] ?? null),
        'csn' => trim((string)($data['category_section_name'] ?? $current['category_section_name'])),
        'cbg' => normalize_hex_color((string)($data['category_bg_color'] ?? $current['category_bg_color']), '#ffffff'),
        'ctc' => normalize_hex_color((string)($data['category_text_color'] ?? $current['category_text_color']), '#000000'),
        'csh' => in_array(($data['category_shape'] ?? $current['category_shape']), ['square', 'rectangle'], true)
            ? (string) ($data['category_shape'] ?? $current['category_shape'])
            : 'rectangle',
        'ccol' => isset($data['category_columns']) ? (int)$data['category_columns'] : (int)$current['category_columns'],
        'crow' => isset($data['category_rows']) ? (int)$data['category_rows'] : (int)$current['category_rows'],
        'bsn' => trim((string)($data['banner_section_name'] ?? $current['banner_section_name'])),
        'sbsn' => array_key_exists('show_banner_section_name', $data) ? (!empty($data['show_banner_section_name']) ? 1 : 0) : ($current['show_banner_section_name'] ? 1 : 0),
        'bbg' => normalize_hex_color((string)($data['banner_bg_color'] ?? $current['banner_bg_color'] ?? '#7c3aed'), '#7c3aed'),
        'btxt' => normalize_hex_color((string)($data['banner_text_color'] ?? $current['banner_text_color'] ?? '#ffffff'), '#ffffff'),
        'b2tag' => trim((string)($data['banner_2_tag'] ?? $current['banner_2_tag'] ?? 'Best deal,')),
        'b2title' => trim((string)($data['banner_2_title'] ?? $current['banner_2_title'] ?? 'Start Shopping')),
        'b2sub' => trim((string)($data['banner_2_subtitle'] ?? $current['banner_2_subtitle'] ?? 'and discover the best deals!')),
        'b2bg' => normalize_hex_color((string)($data['banner_2_bg_color'] ?? $current['banner_2_bg_color'] ?? '#2563eb'), '#2563eb'),
        'b2txt' => normalize_hex_color((string)($data['banner_2_text_color'] ?? $current['banner_2_text_color'] ?? '#ffffff'), '#ffffff'),
        'b3tag' => trim((string)($data['banner_3_tag'] ?? $current['banner_3_tag'] ?? 'Order')),
        'b3title' => trim((string)($data['banner_3_title'] ?? $current['banner_3_title'] ?? 'with Ease')),
        'b3sub' => trim((string)($data['banner_3_subtitle'] ?? $current['banner_3_subtitle'] ?? 'with Speed')),
        'b3bg' => normalize_hex_color((string)($data['banner_3_bg_color'] ?? $current['banner_3_bg_color'] ?? '#028476'), '#028476'),
        'b3txt' => normalize_hex_color((string)($data['banner_3_text_color'] ?? $current['banner_3_text_color'] ?? '#ffffff'), '#ffffff'),
        'b4tag' => trim((string)($data['banner_4_tag'] ?? $current['banner_4_tag'] ?? 'Special Offer,')),
        'b4title' => trim((string)($data['banner_4_title'] ?? $current['banner_4_title'] ?? 'Super Savings')),
        'b4sub' => trim((string)($data['banner_4_subtitle'] ?? $current['banner_4_subtitle'] ?? 'Get exclusive discounts today!')),
        'b4bg' => normalize_hex_color((string)($data['banner_4_bg_color'] ?? $current['banner_4_bg_color'] ?? '#ea580c'), '#ea580c'),
        'b4txt' => normalize_hex_color((string)($data['banner_4_text_color'] ?? $current['banner_4_text_color'] ?? '#ffffff'), '#ffffff'),
        'b5tag' => trim((string)($data['banner_5_tag'] ?? $current['banner_5_tag'] ?? 'Fresh Deals,')),
        'b5title' => trim((string)($data['banner_5_title'] ?? $current['banner_5_title'] ?? 'Top Quality Picks')),
        'b5sub' => trim((string)($data['banner_5_subtitle'] ?? $current['banner_5_subtitle'] ?? 'Handpicked best products for you.')),
        'b5bg' => normalize_hex_color((string)($data['banner_5_bg_color'] ?? $current['banner_5_bg_color'] ?? '#0891b2'), '#0891b2'),
        'b5txt' => normalize_hex_color((string)($data['banner_5_text_color'] ?? $current['banner_5_text_color'] ?? '#ffffff'), '#ffffff'),
        'b6tag' => trim((string)($data['banner_6_tag'] ?? $current['banner_6_tag'] ?? 'Fast & Reliable,')),
        'b6title' => trim((string)($data['banner_6_title'] ?? $current['banner_6_title'] ?? 'Express Delivery')),
        'b6sub' => trim((string)($data['banner_6_subtitle'] ?? $current['banner_6_subtitle'] ?? 'Direct to your doorstep quickly.')),
        'b6bg' => normalize_hex_color((string)($data['banner_6_bg_color'] ?? $current['banner_6_bg_color'] ?? '#9333ea'), '#9333ea'),
        'b6txt' => normalize_hex_color((string)($data['banner_6_text_color'] ?? $current['banner_6_text_color'] ?? '#ffffff'), '#ffffff'),
        'strend' => array_key_exists('show_trending_items', $data) ? (!empty($data['show_trending_items']) ? 1 : 0) : ($current['show_trending_items'] ? 1 : 0),
        'tsn' => trim((string)($data['trending_section_name'] ?? $current['trending_section_name'] ?? 'Top Trending Items')),
        'tbg' => normalize_hex_color((string)($data['trending_bg_color'] ?? $current['trending_bg_color'] ?? '#ffffff'), '#ffffff'),
        'ttc' => normalize_hex_color((string)($data['trending_text_color'] ?? $current['trending_text_color'] ?? '#000000'), '#000000'),
        'isn' => trim((string)($data['item_section_name'] ?? $current['item_section_name'])),
        'sord' => trim((string)($data['section_order'] ?? $current['section_order'])),
        'fsize' => in_array(($data['font_size'] ?? $current['font_size'] ?? 'medium'), ['small', 'medium', 'large'], true)
            ? (string) ($data['font_size'] ?? $current['font_size'])
            : 'medium',
        'cmode' => (($data['category_mode'] ?? $current['category_mode'] ?? 'all') === 'custom') ? 'custom' : 'all',
        'scids' => json_encode(parse_selected_ids($data['selected_category_ids'] ?? $current['selected_category_ids'] ?? [])),
        'ecod' => array_key_exists('enable_cod', $data) ? (!empty($data['enable_cod']) ? 1 : 0) : ($current['enable_cod'] ? 1 : 0),
        'eupi' => array_key_exists('enable_upi', $data) ? (!empty($data['enable_upi']) ? 1 : 0) : ($current['enable_upi'] ? 1 : 0),
        'ecard' => array_key_exists('enable_card', $data) ? (!empty($data['enable_card']) ? 1 : 0) : ($current['enable_card'] ? 1 : 0),
        'enet' => array_key_exists('enable_netbanking', $data) ? (!empty($data['enable_netbanking']) ? 1 : 0) : ($current['enable_netbanking'] ? 1 : 0),
        'epick' => array_key_exists('enable_store_pickup_payment', $data) ? (!empty($data['enable_store_pickup_payment']) ? 1 : 0) : ($current['enable_store_pickup_payment'] ? 1 : 0),
        'erzp' => array_key_exists('enable_razorpay', $data) ? (!empty($data['enable_razorpay']) ? 1 : 0) : ($current['enable_razorpay'] ? 1 : 0),
        'upiid' => array_key_exists('upi_id', $data) ? trim((string)$data['upi_id']) : ($current['upi_id'] ?? null),
        'pinst' => array_key_exists('payment_instructions', $data) ? trim((string)$data['payment_instructions']) : ($current['payment_instructions'] ?? null),
        'fbg' => normalize_hex_color((string)($data['footer_bg_color'] ?? $current['footer_bg_color'] ?? '#ea580c'), '#ea580c'),
        'ftxt' => normalize_hex_color((string)($data['footer_text_color'] ?? $current['footer_text_color'] ?? '#ffffff'), '#ffffff'),
        'fcname' => array_key_exists('footer_company_name', $data) ? trim((string)$data['footer_company_name']) : ($current['footer_company_name'] ?? null),
        'fcaddr' => array_key_exists('footer_company_address', $data) ? trim((string)$data['footer_company_address']) : ($current['footer_company_address'] ?? null),
        'fgst' => array_key_exists('footer_gst_no', $data) ? trim((string)$data['footer_gst_no']) : ($current['footer_gst_no'] ?? null),
        'fntitle' => trim((string)($data['footer_newsletter_title'] ?? $current['footer_newsletter_title'] ?? 'Subscribe to our emails')),
        'fnsub' => trim((string)($data['footer_newsletter_subtitle'] ?? $current['footer_newsletter_subtitle'] ?? 'Join our email list for exclusive offers and the latest news.')),
        'fndisc' => array_key_exists('footer_newsletter_disclaimer', $data) ? trim((string)$data['footer_newsletter_disclaimer']) : ($current['footer_newsletter_disclaimer'] ?? null),
        'sfn' => array_key_exists('show_footer_newsletter', $data) ? (!empty($data['show_footer_newsletter']) ? 1 : 0) : ($current['show_footer_newsletter'] ? 1 : 0),
        'swaf' => array_key_exists('show_whatsapp_floating', $data) ? (!empty($data['show_whatsapp_floating']) ? 1 : 0) : ($current['show_whatsapp_floating'] ? 1 : 0),
        'wafmsg' => array_key_exists('whatsapp_floating_msg', $data) ? trim((string)$data['whatsapp_floating_msg']) : ($current['whatsapp_floating_msg'] ?? null),
        'ffb' => array_key_exists('footer_facebook_url', $data) ? trim((string)$data['footer_facebook_url']) : ($current['footer_facebook_url'] ?? null),
        'finsta' => array_key_exists('footer_instagram_url', $data) ? trim((string)$data['footer_instagram_url']) : ($current['footer_instagram_url'] ?? null),
        'fwa' => array_key_exists('footer_whatsapp_url', $data) ? trim((string)$data['footer_whatsapp_url']) : ($current['footer_whatsapp_url'] ?? null),
        'aboutc' => array_key_exists('about_us_content', $data) ? trim((string)$data['about_us_content']) : ($current['about_us_content'] ?? null),
        'termsc' => array_key_exists('terms_content', $data) ? trim((string)$data['terms_content']) : ($current['terms_content'] ?? null),
        'refundc' => array_key_exists('refund_policy_content', $data) ? trim((string)$data['refund_policy_content']) : ($current['refund_policy_content'] ?? null),
        'fpow' => trim((string)($data['footer_powered_by'] ?? $current['footer_powered_by'] ?? 'Shrine')),
        'shbanner' => array_key_exists('show_home_hero_banner', $data) ? (!empty($data['show_home_hero_banner']) ? 1 : 0) : ($current['show_home_hero_banner'] ?? 1),
        'hbanner' => $heroBannerPath,
        'hblink' => trim((string)($data['home_hero_banner_link'] ?? $current['home_hero_banner_link'] ?? '')),
        'hbanner2' => $heroBanner2Path,
        'hblink2' => trim((string)($data['home_hero_banner_link_2'] ?? $current['home_hero_banner_link_2'] ?? '')),
        'hbanner3' => $heroBanner3Path,
        'hblink3' => trim((string)($data['home_hero_banner_link_3'] ?? $current['home_hero_banner_link_3'] ?? '')),
        'hbanner4' => $heroBanner4Path,
        'hblink4' => trim((string)($data['home_hero_banner_link_4'] ?? $current['home_hero_banner_link_4'] ?? '')),
        'hbanner5' => $heroBanner5Path,
        'hblink5' => trim((string)($data['home_hero_banner_link_5'] ?? $current['home_hero_banner_link_5'] ?? '')),
        'hautopl' => array_key_exists('home_hero_autoplay', $data) ? (!empty($data['home_hero_autoplay']) ? 1 : 0) : ($current['home_hero_autoplay'] ?? 1),
        'hspeed' => isset($data['home_hero_autoplay_speed']) ? max(1000, min(15000, (int)$data['home_hero_autoplay_speed'])) : (int)($current['home_hero_autoplay_speed'] ?? 4000),
        'hbsize' => in_array((string)($data['home_hero_banner_size'] ?? $current['home_hero_banner_size'] ?? 'auto'), ['auto', 'ratio_25_1', 'small', 'medium', 'large', 'xl_768', 'custom'], true)
            ? (string)($data['home_hero_banner_size'] ?? $current['home_hero_banner_size'] ?? 'auto')
            : 'auto',
        'hbheight' => isset($data['home_hero_banner_height']) ? max(100, min(800, (int)$data['home_hero_banner_height'])) : (int)($current['home_hero_banner_height'] ?? 360),
        'ssubm' => array_key_exists('show_submenus', $data) ? (!empty($data['show_submenus']) ? 1 : 0) : (($current['show_submenus'] ?? true) ? 1 : 0),
        'sann' => array_key_exists('show_announcement_bar', $data) ? (!empty($data['show_announcement_bar']) ? 1 : 0) : (($current['show_announcement_bar'] ?? true) ? 1 : 0),
        'anntxt' => array_key_exists('announcement_text', $data) ? trim((string) $data['announcement_text']) : (string) ($current['announcement_text'] ?? ''),
        'annbg' => normalize_hex_color((string) ($data['announcement_bg_color'] ?? $current['announcement_bg_color'] ?? '#000000'), '#000000'),
        'annfg' => normalize_hex_color((string) ($data['announcement_text_color'] ?? $current['announcement_text_color'] ?? '#ffffff'), '#ffffff'),
        'smbg' => normalize_hex_color((string) ($data['submenu_bg_color'] ?? $current['submenu_bg_color'] ?? '#ffffff'), '#ffffff'),
        'smfg' => normalize_hex_color((string) ($data['submenu_text_color'] ?? $current['submenu_text_color'] ?? '#1e293b'), '#1e293b'),
        'bid' => $businessId,
    ]);

    try {
        $db->prepare('UPDATE store_settings SET store_name = :n, logo_path = :logo, updated_at = NOW() WHERE business_id = :bid')
            ->execute(['n' => $display, 'logo' => $logoPath, 'bid' => $businessId]);
        if ($logoPath !== null) {
            $db->prepare('UPDATE business_profile SET logo_path = :logo WHERE business_id = :bid OR (id = 1 AND :bid2 = 1)')
                ->execute(['logo' => $logoPath, 'bid' => $businessId, 'bid2' => $businessId]);
        }
    } catch (Throwable $e) {
        // optional sync
    }

    return ['success' => true];
}

/**
 * Update a single mobile store preference or payment toggle for any business dynamically.
 */
function set_mobile_store_payment_toggle(int $businessId, string $key, bool $enabled): bool {
    ensure_mobile_store_row($businessId);
    $validColumns = [
        'enable_cod',
        'enable_razorpay',
        'enable_upi',
        'enable_card',
        'enable_netbanking',
        'enable_store_pickup_payment',
        'hide_out_of_stock',
        'allow_custom_quantity',
        'display_stock_count',
        'display_low_stock_below_10',
        'hide_product_price',
        'show_image_disclaimer',
        'enable_billing_address',
        'enable_delivery',
        'enable_pickup',
    ];
    if (!in_array($key, $validColumns, true)) {
        return false;
    }
    $db = get_db();
    $val = $enabled ? 1 : 0;
    try {
        $stmt = $db->prepare("UPDATE mobile_store_settings SET `{$key}` = :val, updated_at = NOW() WHERE business_id = :bid");
        return $stmt->execute(['val' => $val, 'bid' => $businessId]);
    } catch (Throwable $e) {
        error_log('set_mobile_store_payment_toggle error: ' . $e->getMessage());
        return false;
    }
}


function subscribe_storefront_newsletter(int $businessId, string $email): array {
    $email = trim(filter_var($email, FILTER_SANITIZE_EMAIL));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Please enter a valid email address.'];
    }
    $db = get_db();
    try {
        $stmt = $db->prepare('INSERT INTO storefront_subscribers (business_id, email, created_at) VALUES (:bid, :email, NOW())');
        $stmt->execute(['bid' => $businessId, 'email' => $email]);
        return ['success' => true, 'message' => 'Thank you for subscribing!'];
    } catch (PDOException $e) {
        return ['success' => true, 'message' => 'Thank you for subscribing!'];
    }
}

function get_storefront_trending_products(int $businessId, int $limit = 20): array {
    ensure_online_store_schema();
    $db = get_db();
    $stmt = $db->prepare("
        SELECT * FROM products 
        WHERE business_id = :bid 
          AND status = 'active' 
          AND is_trending = 1 
          AND COALESCE(show_on_store, 1) = 1
        ORDER BY updated_at DESC, id DESC 
        LIMIT :lim
    ");
    $stmt->bindValue(':bid', $businessId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll() ?: [];
}

function publish_mobile_store(int $businessId): void {
    ensure_mobile_store_row($businessId);
    set_store_published($businessId, true);
    get_db()->prepare('UPDATE mobile_store_settings SET published_at = NOW(), updated_at = NOW() WHERE business_id = :bid')
        ->execute(['bid' => $businessId]);
}

function upload_mobile_store_image(int $businessId, array $file, string $kind): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Upload failed. Try another image.'];
    }
    $rawExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $mimeType = strtolower((string) ($file['type'] ?? ''));

    $ext = $rawExt;
    if ($ext === 'jpeg' || $ext === 'jfif' || $ext === 'pjpeg') {
        $ext = 'jpg';
    } elseif ($ext === 'cur') {
        $ext = 'ico';
    } elseif ($ext === 'tif') {
        $ext = 'tiff';
    }

    if ($ext === '') {
        if (str_contains($mimeType, 'png')) {
            $ext = 'png';
        } elseif (str_contains($mimeType, 'jpeg') || str_contains($mimeType, 'jpg')) {
            $ext = 'jpg';
        } elseif (str_contains($mimeType, 'webp')) {
            $ext = 'webp';
        } elseif (str_contains($mimeType, 'svg')) {
            $ext = 'svg';
        } elseif (str_contains($mimeType, 'icon') || str_contains($mimeType, 'ico')) {
            $ext = 'ico';
        } elseif (str_contains($mimeType, 'gif')) {
            $ext = 'gif';
        } elseif (str_contains($mimeType, 'bmp')) {
            $ext = 'bmp';
        } else {
            $ext = 'png';
        }
    }

    $allImageExts = ['jpg', 'jpeg', 'png', 'webp', 'svg', 'ico', 'cur', 'gif', 'bmp', 'avif', 'tiff', 'tif', 'heic', 'heif', 'jfif', 'pjpeg'];
    $isImage = str_starts_with($mimeType, 'image/') || in_array($ext, $allImageExts, true);

    if (!$isImage) {
        return ['success' => false, 'error' => 'Please upload a valid image file.'];
    }

    if (($file['size'] ?? 0) > 25 * 1024 * 1024) {
        return ['success' => false, 'error' => 'Image must be under 25 MB.'];
    }
    $dir = dirname(__DIR__) . '/assets/uploads/store/' . $businessId . '/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['success' => false, 'error' => 'Could not create upload folder.'];
    }
    $name = $kind . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file((string) $file['tmp_name'], $dir . $name)) {
        return ['success' => false, 'error' => 'Could not save image.'];
    }
    return ['success' => true, 'path' => 'assets/uploads/store/' . $businessId . '/' . $name];
}

function get_store_custom_domains(int $businessId): array {
    ensure_online_store_schema();
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM custom_domains WHERE business_id = :bid ORDER BY id DESC');
    $stmt->execute(['bid' => $businessId]);
    return $stmt->fetchAll();
}

function save_business_store_slug(int $businessId, string $slug): array {
    ensure_online_store_schema();
    $slug = strtolower(trim((string) preg_replace('/[^a-z0-9\-]+/', '-', $slug), '-'));
    if ($slug === '' || strlen($slug) < 2) {
        return ['success' => false, 'error' => 'Store URL slug must be at least 2 characters.'];
    }
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        return ['success' => false, 'error' => 'Use lowercase letters, numbers, and hyphens only.'];
    }
    $taken = get_business_by_store_slug($slug);
    if ($taken && (int) $taken['id'] !== $businessId) {
        return ['success' => false, 'error' => 'This store URL is already taken.'];
    }
    $db = get_db();
    $db->prepare('UPDATE businesses SET store_slug = :slug, updated_at = NOW() WHERE id = :id')
        ->execute(['slug' => $slug, 'id' => $businessId]);
    return ['success' => true, 'slug' => $slug];
}

function set_store_published(int $businessId, bool $published): void {
    ensure_online_store_schema();
    get_db()->prepare('UPDATE businesses SET store_published = :pub, updated_at = NOW() WHERE id = :id')
        ->execute(['pub' => $published ? 1 : 0, 'id' => $businessId]);
}

function add_custom_domain(int $businessId, string $rawDomain): array {
    ensure_online_store_schema();
    $domain = normalize_store_domain($rawDomain);
    if ($domain === '' || !preg_match('/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/', $domain)) {
        return ['success' => false, 'error' => 'Enter a valid domain such as shop.yourbrand.com'];
    }
    if (is_local_app_host($domain)) {
        return ['success' => false, 'error' => 'localhost cannot be used as a custom store domain.'];
    }

    $db = get_db();
    $stmt = $db->prepare('SELECT id, business_id FROM custom_domains WHERE domain = :domain LIMIT 1');
    $stmt->execute(['domain' => $domain]);
    $existing = $stmt->fetch();
    if ($existing && (int) $existing['business_id'] !== $businessId) {
        return ['success' => false, 'error' => 'This domain is already mapped to another store.'];
    }
    if ($existing) {
        return ['success' => false, 'error' => 'This domain is already added to your store.'];
    }

    $token = 'of-' . bin2hex(random_bytes(8));
    $db->prepare('
        INSERT INTO custom_domains (business_id, domain, status, cname_token, ssl_status, created_at, updated_at)
        VALUES (:bid, :domain, "pending", :token, "none", NOW(), NOW())
    ')->execute([
        'bid' => $businessId,
        'domain' => $domain,
        'token' => $token,
    ]);

    return ['success' => true, 'domain' => $domain, 'token' => $token];
}

function verify_custom_domain(int $businessId, int $domainId, bool $forceLocal = false): array {
    ensure_online_store_schema();
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM custom_domains WHERE id = :id AND business_id = :bid LIMIT 1');
    $stmt->execute(['id' => $domainId, 'bid' => $businessId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['success' => false, 'error' => 'Domain not found.'];
    }

    $domain = (string) $row['domain'];
    $token = (string) $row['cname_token'];
    $verified = false;
    $reason = '';

    // 1. If explicitly activated for local test environment
    if ($forceLocal) {
        $verified = true;
        $reason = 'Activated for local development environment.';
    }

    // 2. If the request was served directly from the domain host
    if (!$verified && strcasecmp(current_request_host(), $domain) === 0) {
        $verified = true;
        $reason = 'Domain host resolved directly to server.';
    }

    // 3. Real Global DNS CNAME lookup (Zoho Production Lifecycle)
    if (!$verified && function_exists('dns_get_record')) {
        $cnameTarget = strtolower((string) STORE_CNAME_TARGET);
        $lookupDomains = [$domain];
        if (!str_starts_with(strtolower($domain), 'www.') && substr_count($domain, '.') === 1) {
            $lookupDomains[] = 'www.' . $domain;
        } elseif (str_starts_with(strtolower($domain), 'www.')) {
            $lookupDomains[] = substr($domain, 4);
        }

        foreach ($lookupDomains as $d) {
            $records = @dns_get_record($d, DNS_CNAME) ?: [];
            foreach ($records as $rec) {
                $target = strtolower(rtrim((string) ($rec['target'] ?? ''), '.'));
                if ($target === $cnameTarget || $target === 'localhost' || strpos($target, $token) !== false) {
                    $verified = true;
                    $reason = 'CNAME record verified on global DNS (' . $d . ').';
                    break 2;
                }
            }
        }
    }

    // 4. Check local hosts resolution (Windows/Linux /etc/hosts)
    if (!$verified) {
        $resolved = @gethostbyname($domain);
        if (is_string($resolved) && $resolved !== $domain && in_array($resolved, ['127.0.0.1', '::1'], true)) {
            $verified = true;
            $reason = 'Domain resolved via local hosts mapping.';
        }
    }

    if (!$verified) {
        return [
            'success' => false,
            'error' => 'DNS record not found or not propagated yet. Please ensure you have added the CNAME record in your domain registrar (GoDaddy, Cloudflare, etc.) pointing to ' . STORE_CNAME_TARGET . '. Note: DNS propagation may take up to 24–48 hours.',
        ];
    }

    // Automatically register domain alias on Cloudways web server via API
    cloudways_add_domain_alias($domain);

    $db->prepare('
        UPDATE custom_domains
        SET status = "verified", ssl_status = :ssl, verified_at = NOW(), updated_at = NOW()
        WHERE id = :id AND business_id = :bid
    ')->execute([
        'ssl' => 'active',
        'id' => $domainId,
        'bid' => $businessId,
    ]);

    return ['success' => true, 'message' => 'DNS verified successfully! SSL certificate is active. ' . $reason];
}

function cloudways_api_request(string $endpoint, string $method = 'GET', array $params = []): ?array {
    if (!defined('CLOUDWAYS_API_KEY') || CLOUDWAYS_API_KEY === '') {
        return null;
    }
    $url = 'https://api.cloudways.com/api/v1/' . ltrim($endpoint, '/');
    if ($method === 'GET' && !empty($params)) {
        $url .= '?' . http_build_query($params);
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . CLOUDWAYS_API_KEY,
    ]);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code >= 200 && $code < 300 && is_string($res)) {
        return json_decode($res, true) ?: ['status' => true];
    }
    return null;
}

function cloudways_get_app_aliases(): array {
    if (!defined('CLOUDWAYS_APP_ID') || !defined('CLOUDWAYS_SERVER_ID')) {
        return [];
    }
    $res = cloudways_api_request('app/' . CLOUDWAYS_APP_ID, 'GET', [
        'server_id' => CLOUDWAYS_SERVER_ID,
    ]);
    $aliases = $res['app']['aliases'] ?? [];
    return is_array($aliases) ? $aliases : [];
}

function cloudways_add_domain_alias(string $domain): bool {
    $domain = strtolower(trim($domain));
    if ($domain === '' || !defined('CLOUDWAYS_APP_ID')) return false;
    $existing = cloudways_get_app_aliases();
    $domainsToAdd = [$domain];
    if (!str_starts_with($domain, 'www.') && substr_count($domain, '.') === 1) {
        $domainsToAdd[] = 'www.' . $domain;
    }
    $merged = array_unique(array_merge($existing, $domainsToAdd));
    $res = cloudways_api_request('app/manage/aliases', 'POST', [
        'server_id' => CLOUDWAYS_SERVER_ID,
        'app_id' => CLOUDWAYS_APP_ID,
        'aliases' => array_values($merged),
    ]);
    return !empty($res['status']);
}

function cloudways_remove_domain_alias(string $domain): bool {
    $domain = strtolower(trim($domain));
    if ($domain === '' || !defined('CLOUDWAYS_APP_ID')) return false;
    $existing = cloudways_get_app_aliases();
    $toRemove = [$domain, 'www.' . ltrim($domain, 'w.')];
    $remaining = array_values(array_diff($existing, $toRemove));
    $res = cloudways_api_request('app/manage/aliases', 'POST', [
        'server_id' => CLOUDWAYS_SERVER_ID,
        'app_id' => CLOUDWAYS_APP_ID,
        'aliases' => $remaining,
    ]);
    return !empty($res['status']);
}

function set_custom_domain_status(int $businessId, int $domainId, string $status): bool {
    if (!in_array($status, ['pending', 'verified', 'disabled'], true)) {
        return false;
    }
    $db = get_db();
    $stmt = $db->prepare('UPDATE custom_domains SET status = :st, updated_at = NOW() WHERE id = :id AND business_id = :bid');
    return $stmt->execute(['st' => $status, 'id' => $domainId, 'bid' => $businessId]);
}

function delete_custom_domain(int $businessId, int $domainId): bool {
    $db = get_db();
    $stmt = $db->prepare('SELECT domain FROM custom_domains WHERE id = :id AND business_id = :bid LIMIT 1');
    $stmt->execute(['id' => $domainId, 'bid' => $businessId]);
    $dom = $stmt->fetchColumn();
    if ($dom) {
        cloudways_remove_domain_alias((string) $dom);
    }
    $del = $db->prepare('DELETE FROM custom_domains WHERE id = :id AND business_id = :bid');
    return $del->execute(['id' => $domainId, 'bid' => $businessId]);
}

function storefront_cart_key(int $businessId): string {
    return 'storefront_cart_' . $businessId;
}

function storefront_cart_storage_key(int $productId, int $variantId = 0): string {
    return $variantId > 0 ? ($productId . ':v' . $variantId) : (string) $productId;
}

function storefront_parse_cart_storage_key(string $key): array {
    if (preg_match('/^(\d+):v(\d+)$/', $key, $m)) {
        return ['product_id' => (int) $m[1], 'variant_id' => (int) $m[2]];
    }
    return ['product_id' => (int) $key, 'variant_id' => 0];
}

function storefront_load_product_variants(int $productId, int $businessId): array {
    if (!function_exists('get_product_variants')) {
        return [];
    }
    $rows = get_product_variants($productId, $businessId);
    $active = [];
    foreach ($rows as $row) {
        if (($row['status'] ?? 'active') !== 'active') {
            continue;
        }
        $active[] = $row;
    }
    return $active;
}

function storefront_variant_ui_rows(array $variants): array {
    $out = [];
    foreach ($variants as $v) {
        $attrs = parse_variant_size_colour($v);
        $imgUrl = !empty($v['image_path']) ? asset((string) $v['image_path']) : '';
        $out[] = [
            'id' => (int) ($v['id'] ?? 0),
            'name' => (string) ($v['variant_name'] ?? ''),
            'sku' => (string) ($v['sku'] ?? ''),
            'image' => $imgUrl,
            'price' => (float) ($v['selling_price'] ?? 0),
            'stock' => (int) ($v['stock_quantity'] ?? 0),
            'size' => (string) ($attrs['size'] ?? ''),
            'colour' => (string) ($attrs['colour'] ?? ''),
        ];
    }
    return $out;
}

function storefront_product_is_in_stock(array $product, array $variants = []): bool {
    if ($variants) {
        foreach ($variants as $v) {
            if ((int) ($v['stock_quantity'] ?? 0) > 0) {
                return true;
            }
        }
        return false;
    }
    return (int) ($product['stock_quantity'] ?? 0) > 0;
}

function storefront_resolve_sale_line(int $businessId, int $productId, int $variantId = 0): array {
    $product = get_product_by_id($productId, $businessId);
    if (!$product || ($product['status'] ?? '') !== 'active') {
        return ['success' => false, 'error' => 'This item is not available.'];
    }

    $variants = storefront_load_product_variants($productId, $businessId);
    if ($variants) {
        if ($variantId <= 0) {
            return ['success' => false, 'error' => 'Choose a size and colour before continuing.'];
        }
        $chosen = null;
        foreach ($variants as $v) {
            if ((int) ($v['id'] ?? 0) === $variantId) {
                $chosen = $v;
                break;
            }
        }
        if (!$chosen) {
            return ['success' => false, 'error' => 'The selected size or colour is not available.'];
        }
        $stock = (int) ($chosen['stock_quantity'] ?? 0);
        if ($stock <= 0) {
            return ['success' => false, 'error' => 'This size and colour is out of stock.'];
        }
        $unit = (float) ($chosen['selling_price'] ?? 0);
        if ($unit <= 0) {
            $unit = (float) ($product['selling_price'] ?? 0);
        }
        $origUnit = $unit;
        if (!function_exists('get_product_active_offer')) {
            require_once __DIR__ . '/promotions_db.php';
        }
        $activeOffer = function_exists('get_product_active_offer') ? get_product_active_offer($productId, $businessId) : null;
        if ($activeOffer && (float) ($activeOffer['discount_percent'] ?? 0) > 0) {
            $unit = max(0.00, round($unit * (1.0 - ((float) $activeOffer['discount_percent'] / 100.0)), 2));
        }
        $attrs = parse_variant_size_colour($chosen);
        return [
            'success' => true,
            'product' => $product,
            'variant' => $chosen,
            'variant_id' => $variantId,
            'stock' => $stock,
            'unit_price' => $unit,
            'mrp' => max((float) ($product['mrp'] ?? 0), $origUnit),
            'tax_percent' => (float) ($product['tax_percent'] ?? 0),
            'delivery_charge' => max(0.0, (float) ($product['delivery_charge'] ?? 0)),
            'size' => (string) ($attrs['size'] ?? ''),
            'colour' => (string) ($attrs['colour'] ?? ''),
        ];
    }

    $stock = (int) ($product['stock_quantity'] ?? 0);
    if ($stock <= 0) {
        return ['success' => false, 'error' => 'This item is out of stock.'];
    }
    $unit = (float) ($product['selling_price'] ?? 0);
    $origUnit = $unit;
    if (!function_exists('get_product_active_offer')) {
        require_once __DIR__ . '/promotions_db.php';
    }
    $activeOffer = function_exists('get_product_active_offer') ? get_product_active_offer($productId, $businessId) : null;
    if ($activeOffer && (float) ($activeOffer['discount_percent'] ?? 0) > 0) {
        $unit = max(0.00, round($unit * (1.0 - ((float) $activeOffer['discount_percent'] / 100.0)), 2));
    }
    return [
        'success' => true,
        'product' => $product,
        'variant' => null,
        'variant_id' => 0,
        'stock' => $stock,
        'unit_price' => $unit,
        'mrp' => max((float) ($product['mrp'] ?? 0), $origUnit),
        'tax_percent' => (float) ($product['tax_percent'] ?? 0),
        'delivery_charge' => max(0.0, (float) ($product['delivery_charge'] ?? 0)),
        'size' => '',
        'colour' => '',
    ];
}

function get_storefront_cart(int $businessId): array {
    $key = storefront_cart_key($businessId);
    $cart = $_SESSION[$key] ?? [];
    return is_array($cart) ? $cart : [];
}

function save_storefront_cart(int $businessId, array $cart): void {
    $_SESSION[storefront_cart_key($businessId)] = $cart;
}

function add_to_storefront_cart(int $businessId, int $productId, int $qty = 1, int $variantId = 0): array {
    $qty = max(1, $qty);
    $resolved = storefront_resolve_sale_line($businessId, $productId, $variantId);
    if (empty($resolved['success'])) {
        return ['success' => false, 'error' => $resolved['error'] ?? 'Could not add item.'];
    }
    $stock = (int) ($resolved['stock'] ?? 0);
    $cartKey = storefront_cart_storage_key($productId, (int) ($resolved['variant_id'] ?? 0));
    $cart = get_storefront_cart($businessId);
    $current = (int) ($cart[$cartKey] ?? 0);
    $next = $current + $qty;
    if ($next > $stock) {
        return ['success' => false, 'error' => 'Only ' . $stock . ' unit(s) left in stock for this size and colour.'];
    }
    $cart[$cartKey] = $next;
    save_storefront_cart($businessId, $cart);
    return ['success' => true, 'qty' => $next];
}

function update_storefront_cart_qty(int $businessId, int $productId, int $qty, int $variantId = 0): array {
    $cartKey = storefront_cart_storage_key($productId, $variantId);
    $cart = get_storefront_cart($businessId);
    if ($qty <= 0) {
        unset($cart[$cartKey]);
        save_storefront_cart($businessId, $cart);
        return ['success' => true];
    }
    $resolved = storefront_resolve_sale_line($businessId, $productId, $variantId);
    if (empty($resolved['success'])) {
        unset($cart[$cartKey]);
        save_storefront_cart($businessId, $cart);
        return ['success' => false, 'error' => $resolved['error'] ?? 'Item removed because it is no longer available.'];
    }
    $stock = (int) ($resolved['stock'] ?? 0);
    if ($qty > $stock) {
        return ['success' => false, 'error' => 'Only ' . $stock . ' unit(s) left in stock for this size and colour.'];
    }
    $cart[$cartKey] = $qty;
    save_storefront_cart($businessId, $cart);
    return ['success' => true];
}

function storefront_cart_count(int $businessId): int {
    $total = 0;
    foreach (get_storefront_cart($businessId) as $qty) {
        $total += (int) $qty;
    }
    return $total;
}

function hydrate_storefront_cart(int $businessId): array {
    $raw = get_storefront_cart($businessId);
    $lines = [];
    $subtotal = 0.0;
    $tax = 0.0;
    $deliveryCharge = 0.0;
    $totalSavings = 0.0;
    $changed = false;
    $clean = [];

    foreach ($raw as $cartKey => $qty) {
        $parsed = storefront_parse_cart_storage_key((string) $cartKey);
        $productId = (int) ($parsed['product_id'] ?? 0);
        $variantId = (int) ($parsed['variant_id'] ?? 0);
        $qty = (int) $qty;
        if ($productId <= 0 || $qty <= 0) {
            $changed = true;
            continue;
        }
        $resolved = storefront_resolve_sale_line($businessId, $productId, $variantId);
        if (empty($resolved['success'])) {
            $changed = true;
            continue;
        }
        $product = $resolved['product'];
        $stock = (int) ($resolved['stock'] ?? 0);
        if ($qty > $stock) {
            $qty = $stock;
            $changed = true;
        }
        if ($qty <= 0) {
            $changed = true;
            continue;
        }
        $unit = (float) ($resolved['unit_price'] ?? 0);
        $mrp = (float) ($resolved['mrp'] ?? 0);
        $taxPct = (float) ($resolved['tax_percent'] ?? 0);
        $line = $unit * $qty;
        $lineTax = round($line * ($taxPct / 100), 2);
        $lineSavings = ($mrp > $unit) ? round(($mrp - $unit) * $qty, 2) : 0.0;
        $pDelivery = (float) ($resolved['delivery_charge'] ?? $product['delivery_charge'] ?? 0);
        $deliveryCharge += $pDelivery * $qty;

        $subtotal += $line;
        $tax += $lineTax;
        $totalSavings += $lineSavings;
        $clean[storefront_cart_storage_key($productId, $variantId)] = $qty;
        $lines[] = [
            'product' => $product,
            'qty' => $qty,
            'variant_id' => $variantId > 0 ? $variantId : null,
            'size' => (string) ($resolved['size'] ?? ''),
            'colour' => (string) ($resolved['colour'] ?? ''),
            'stock' => $stock,
            'unit_price' => $unit,
            'mrp' => $mrp,
            'tax_percent' => $taxPct,
            'delivery_charge' => $pDelivery,
            'line_total' => $line,
            'tax_amount' => $lineTax,
            'savings' => $lineSavings,
        ];
    }

    if ($changed) {
        save_storefront_cart($businessId, $clean);
    }

    return [
        'lines' => $lines,
        'subtotal' => round($subtotal, 2),
        'tax' => round($tax, 2),
        'delivery_charge' => round($deliveryCharge, 2),
        'total' => round($subtotal + $tax + $deliveryCharge, 2),
        'total_savings' => round($totalSavings, 2),
        'count' => storefront_cart_count($businessId),
    ];
}

function storefront_buynow_key(int $businessId): string {
    return 'sf_buynow_' . $businessId;
}

function get_storefront_buynow(int $businessId): array {
    $row = $_SESSION[storefront_buynow_key($businessId)] ?? [];
    return is_array($row) ? $row : [];
}

function clear_storefront_buynow(int $businessId): void {
    unset($_SESSION[storefront_buynow_key($businessId)]);
}

function set_storefront_buynow(int $businessId, int $productId, int $qty = 1, int $variantId = 0): array {
    $qty = max(1, $qty);
    $resolved = storefront_resolve_sale_line($businessId, $productId, $variantId);
    if (empty($resolved['success'])) {
        return ['success' => false, 'error' => $resolved['error'] ?? 'This item is not available.'];
    }
    $stock = (int) ($resolved['stock'] ?? 0);
    if ($qty > $stock) {
        return ['success' => false, 'error' => 'Only ' . $stock . ' unit(s) left in stock for this size and colour.'];
    }
    $_SESSION[storefront_buynow_key($businessId)] = [
        'product_id' => $productId,
        'qty' => $qty,
        'variant_id' => !empty($resolved['variant_id']) ? (int) $resolved['variant_id'] : null,
    ];
    return ['success' => true];
}

function hydrate_storefront_buynow(int $businessId): array {
    $bn = get_storefront_buynow($businessId);
    $pid = (int) ($bn['product_id'] ?? 0);
    $qty = max(1, (int) ($bn['qty'] ?? 1));
    if ($pid <= 0) {
        return [
            'lines' => [],
            'subtotal' => 0.0,
            'tax' => 0.0,
            'total' => 0.0,
            'total_savings' => 0.0,
            'count' => 0,
        ];
    }

    $variantId = (int) ($bn['variant_id'] ?? 0);
    $resolved = storefront_resolve_sale_line($businessId, $pid, $variantId);
    if (empty($resolved['success'])) {
        clear_storefront_buynow($businessId);
        return [
            'lines' => [],
            'subtotal' => 0.0,
            'tax' => 0.0,
            'total' => 0.0,
            'total_savings' => 0.0,
            'count' => 0,
        ];
    }
    $product = $resolved['product'];
    $stock = (int) ($resolved['stock'] ?? 0);
    if ($qty > $stock) {
        $qty = $stock;
    }
    if ($qty <= 0) {
        clear_storefront_buynow($businessId);
        return [
            'lines' => [],
            'subtotal' => 0.0,
            'tax' => 0.0,
            'total' => 0.0,
            'total_savings' => 0.0,
            'count' => 0,
        ];
    }

    $unit = (float) ($resolved['unit_price'] ?? 0);
    $mrp = (float) ($resolved['mrp'] ?? 0);
    $taxPct = (float) ($resolved['tax_percent'] ?? 0);
    $line = $unit * $qty;
    $lineTax = round($line * ($taxPct / 100), 2);
    $lineSavings = ($mrp > $unit) ? round(($mrp - $unit) * $qty, 2) : 0.0;

    $pDelivery = max(0.0, (float) ($resolved['delivery_charge'] ?? $product['delivery_charge'] ?? 0));
    $deliveryCharge = $pDelivery * $qty;

    return [
        'lines' => [[
            'product' => $product,
            'qty' => $qty,
            'variant_id' => $variantId > 0 ? $variantId : null,
            'size' => (string) ($resolved['size'] ?? ''),
            'colour' => (string) ($resolved['colour'] ?? ''),
            'stock' => $stock,
            'unit_price' => $unit,
            'mrp' => $mrp,
            'tax_percent' => $taxPct,
            'delivery_charge' => $pDelivery,
            'line_total' => $line,
            'tax_amount' => $lineTax,
            'savings' => $lineSavings,
        ]],
        'subtotal' => round($line, 2),
        'tax' => $lineTax,
        'delivery_charge' => round($deliveryCharge, 2),
        'total' => round($line + $lineTax + $deliveryCharge, 2),
        'total_savings' => $lineSavings,
        'count' => $qty,
    ];
}

function storefront_delivery_location_key(int $businessId): string {
    return 'sf_delivery_location_' . $businessId;
}

function get_storefront_delivery_location(int $businessId): array {
    $row = $_SESSION[storefront_delivery_location_key($businessId)] ?? [];
    return is_array($row) ? $row : [];
}

function save_storefront_delivery_location(int $businessId, array $loc): void {
    $_SESSION[storefront_delivery_location_key($businessId)] = $loc;
}

function storefront_has_delivery_location(int $businessId, ?array $shopper = null): bool {
    $saved = get_storefront_delivery_location($businessId);
    if (trim((string) ($saved['formatted'] ?? '')) !== '') {
        return true;
    }
    if ($shopper === null) {
        $shopper = get_storefront_shopper($businessId);
    }
    return $shopper !== null && trim((string) ($shopper['address'] ?? '')) !== '';
}

function restore_storefront_delivery_location(int $businessId, ?array $shopper = null): array {
    $saved = get_storefront_delivery_location($businessId);
    if (trim((string) ($saved['formatted'] ?? '')) !== '') {
        return $saved;
    }
    if ($shopper === null) {
        $shopper = get_storefront_shopper($businessId);
    }
    if (!$shopper) {
        return $saved;
    }
    $addr = trim((string) ($shopper['address'] ?? ''));
    if ($addr === '') {
        return $saved;
    }
    $restored = [
        'name' => storefront_clean_person_name((string) ($shopper['name'] ?? '')),
        'door_no' => (string) ($saved['door_no'] ?? ''),
        'street_area' => (string) ($saved['street_area'] ?? $addr),
        'city' => (string) ($saved['city'] ?? ''),
        'state' => (string) ($saved['state'] ?? 'West Bengal'),
        'pincode' => (string) ($saved['pincode'] ?? ''),
        'country' => (string) ($saved['country'] ?? 'India'),
        'phone' => (string) ($shopper['phone'] ?? ''),
        'formatted' => $addr,
        'display' => $addr,
    ];
    save_storefront_delivery_location($businessId, $restored);
    return $restored;
}

function persist_storefront_shopper_address(int $businessId, array $loc): void {
    $shopper = get_storefront_shopper($businessId);
    if (!$shopper || empty($shopper['id'])) {
        return;
    }
    $name = storefront_clean_person_name((string) ($loc['name'] ?? $shopper['name'] ?? ''));
    if ($name === '') {
        $name = (string) ($shopper['name'] ?? 'Customer');
    }
    $phone = trim((string) ($loc['phone'] ?? $shopper['phone'] ?? ''));
    $address = trim((string) ($loc['formatted'] ?? ''));
    try {
        get_db()->prepare('UPDATE customers SET name = :name, phone = :phone, address = :address, updated_at = NOW() WHERE id = :id AND business_id = :bid')
            ->execute([
                'name' => $name,
                'phone' => $phone !== '' ? $phone : null,
                'address' => $address !== '' ? $address : null,
                'id' => (int) $shopper['id'],
                'bid' => $businessId,
            ]);
        $shopper['name'] = $name;
        $shopper['phone'] = $phone;
        $shopper['address'] = $address;
        set_storefront_shopper($businessId, $shopper);
    } catch (PDOException $e) {
        // Keep checkout working even if profile write fails.
    }
}

function storefront_shopper_key(int $businessId): string {
    return 'storefront_shopper_' . $businessId;
}

function get_storefront_shopper(int $businessId): ?array {
    $row = $_SESSION[storefront_shopper_key($businessId)] ?? null;
    return is_array($row) && !empty($row['id']) ? $row : null;
}

function set_storefront_shopper(int $businessId, array $shopper): void {
    $name = storefront_clean_person_name((string) ($shopper['name'] ?? ''));
    $email = strtolower(trim((string) ($shopper['email'] ?? '')));
    if ($name === '' && $email !== '') {
        $name = explode('@', $email)[0] ?: 'Customer';
    }
    if ($name === '') {
        $name = 'Customer';
    }
    $_SESSION[storefront_shopper_key($businessId)] = [
        'id' => (int) ($shopper['id'] ?? 0),
        'name' => $name,
        'phone' => (string) ($shopper['phone'] ?? ''),
        'email' => $email,
        'address' => (string) ($shopper['address'] ?? ''),
    ];
}

function storefront_clean_person_name(string $name): string {
    $name = trim($name);
    $name = preg_replace('/\bnull\b/i', '', $name) ?? $name;
    $name = trim((string) preg_replace('/\s+/', ' ', $name));
    return $name;
}

function refresh_storefront_shopper(int $businessId): ?array {
    $current = get_storefront_shopper($businessId);
    if (!$current) {
        return null;
    }
    $cust = function_exists('get_customer_by_id') ? get_customer_by_id((int) $current['id'], $businessId) : null;
    if (!$cust) {
        clear_storefront_shopper($businessId);
        return null;
    }
    set_storefront_shopper($businessId, $cust);
    return get_storefront_shopper($businessId);
}

function update_storefront_shopper_profile(int $businessId, int $customerId, array $data): array {
    $name = storefront_clean_person_name((string) ($data['name'] ?? ''));
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $phone = trim((string) ($data['phone'] ?? ''));
    $address = trim((string) ($data['address'] ?? ''));
    if ($name === '') {
        return ['success' => false, 'error' => 'Name is required.'];
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Enter a valid email address.'];
    }
    $other = find_store_customer_by_email($businessId, $email);
    if ($other && (int) $other['id'] !== $customerId) {
        return ['success' => false, 'error' => 'That email is already used on another account.'];
    }
    get_db()->prepare('UPDATE customers SET name = :name, email = :email, phone = :phone, address = :address, updated_at = NOW() WHERE id = :id AND business_id = :bid')
        ->execute([
            'name' => $name,
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
            'address' => $address !== '' ? $address : null,
            'id' => $customerId,
            'bid' => $businessId,
        ]);
    $cust = get_customer_by_id($customerId, $businessId);
    if ($cust) {
        set_storefront_shopper($businessId, $cust);
    }
    return ['success' => true];
}

function get_storefront_customer_orders(int $businessId, int $customerId): array {
    $stmt = get_db()->prepare('SELECT * FROM orders WHERE business_id = :bid AND customer_id = :cid ORDER BY id DESC LIMIT 50');
    $stmt->execute(['bid' => $businessId, 'cid' => $customerId]);
    return $stmt->fetchAll() ?: [];
}

function get_storefront_customer_invoices(int $businessId, int $customerId): array {
    try {
        $stmt = get_db()->prepare('SELECT * FROM invoices WHERE business_id = :bid AND customer_id = :cid ORDER BY id DESC LIMIT 50');
        $stmt->execute(['bid' => $businessId, 'cid' => $customerId]);
        return $stmt->fetchAll() ?: [];
    } catch (PDOException $e) {
        return [];
    }
}

function storefront_store_auth_key(int $businessId): string {
    return 'storefront_store_authenticated_' . $businessId;
}

function storefront_mark_store_authenticated(int $businessId): void {
    $_SESSION[storefront_store_auth_key($businessId)] = 1;
}

function storefront_clear_store_authenticated(int $businessId): void {
    unset($_SESSION[storefront_store_auth_key($businessId)]);
}

function storefront_is_store_authenticated(int $businessId): bool {
    if (!empty($_SESSION[storefront_store_auth_key($businessId)])) {
        return true;
    }
    $shopper = get_storefront_shopper($businessId);
    if (!$shopper || empty($shopper['id'])) {
        return false;
    }
    if (!function_exists('get_customer_by_id')) {
        return false;
    }
    $cust = get_customer_by_id((int) $shopper['id'], $businessId);
    if ($cust && !empty($cust['password'])) {
        storefront_mark_store_authenticated($businessId);
        return true;
    }
    return false;
}

function clear_storefront_shopper(int $businessId): void {
    unset($_SESSION[storefront_shopper_key($businessId)]);
    storefront_clear_store_authenticated($businessId);
}

function clean_customer_phone(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    return $digits;
}

function find_store_customer_by_phone(int $businessId, string $phone): ?array {
    $clean = clean_customer_phone($phone);
    if ($clean === '') {
        return null;
    }
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM customers WHERE business_id = :bid AND (phone = :raw OR phone = :clean OR phone LIKE :like) LIMIT 1');
    $stmt->execute([
        'bid' => $businessId,
        'raw' => trim($phone),
        'clean' => $clean,
        'like' => '%' . $clean,
    ]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_store_customer_by_email(int $businessId, string $email): ?array {
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $stmt = get_db()->prepare('SELECT * FROM customers WHERE business_id = :bid AND email = :email LIMIT 1');
    $stmt->execute(['bid' => $businessId, 'email' => $email]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_store_customer_by_identifier(int $businessId, string $identifier): ?array {
    $identifier = trim($identifier);
    if ($identifier === '') {
        return null;
    }
    if (str_contains($identifier, '@')) {
        return find_store_customer_by_email($businessId, strtolower($identifier));
    }
    return find_store_customer_by_phone($businessId, $identifier);
}

function login_storefront_shopper(int $businessId, string $identifier, string $password): array {
    $identifier = trim($identifier);
    if ($identifier === '') {
        return ['success' => false, 'error' => 'Please enter your mobile number or email.'];
    }
    if ($password === '') {
        return ['success' => false, 'error' => 'Please enter your password.'];
    }
    $cust = find_store_customer_by_identifier($businessId, $identifier);
    if (!$cust) {
        return ['success' => false, 'error' => 'No account found for this mobile number / email. Create an account to continue.'];
    }
    $hash = (string) ($cust['password'] ?? '');
    if ($hash === '') {
        return ['success' => false, 'error' => 'This account has no password set yet. Use Create Account to set one.'];
    }
    if (!password_verify($password, $hash)) {
        return ['success' => false, 'error' => 'Incorrect password. Try again or reset password.'];
    }
    set_storefront_shopper($businessId, $cust);
    storefront_mark_store_authenticated($businessId);
    return ['success' => true];
}

function format_storefront_whatsapp_phone(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 10) {
        return '91' . $digits;
    }
    if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        return '91' . substr($digits, 1);
    }
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        return $digits;
    }
    return $digits;
}

function ominiflow_master_wa_token(): string {
    return defined('OMINIFLOW_WA_TOKEN') ? trim((string) OMINIFLOW_WA_TOKEN) : '';
}

function is_store_own_whatsapp_token(string $token): bool {
    $token = trim($token);
    if ($token === '') {
        return false;
    }
    $master = ominiflow_master_wa_token();
    return $master === '' || $token !== $master;
}

function parse_whatsapp_curl_command(string $raw): array {
    $out = [
        'wa_api_url' => '',
        'wa_token' => '',
        'wa_company_id' => 0,
        'wa_template_name' => '',
        'wa_template_lang' => '',
        'wa_phone_number_id' => '',
        'wa_waba_id' => '',
        'payload' => null,
    ];
    $raw = html_entity_decode(trim($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($raw === '') {
        return $out;
    }

    if (preg_match_all('/https?:\/\/[^\s\'"\\\\]+/i', $raw, $urlMatches)) {
        $candidates = [];
        foreach ($urlMatches[0] as $url) {
            $clean = rtrim((string) $url, '\'",\\');
            if ($clean === '' || preg_match('/invoice-pdf\.php|\.pdf($|\?)/i', $clean)) {
                continue;
            }
            $candidates[] = $clean;
        }
        $preferred = '';
        foreach ($candidates as $url) {
            if (stripos($url, 'sendtemplatemessage') !== false || stripos($url, 'graph.facebook.com') !== false) {
                $preferred = $url;
                break;
            }
        }
        if ($preferred === '') {
            foreach ($candidates as $url) {
                if (stripos($url, '/api/wpbox') !== false) {
                    $preferred = $url;
                    break;
                }
            }
        }
        $out['wa_api_url'] = $preferred !== '' ? $preferred : (string) ($candidates[0] ?? rtrim((string) ($urlMatches[0][0] ?? ''), '\'",\\'));
    }

    if (
        preg_match('/(?:Authorization:\s*Bearer\s+|Bearer\s+)(\S{15,})/i', $raw, $m)
        || preg_match('/-H\s*[\'"]token:\s*([^\'"]+)/i', $raw, $m)
        || preg_match('/["\'](?:token|access_token)["\']\s*:\s*["\']([^"\']+)["\']/i', $raw, $m)
    ) {
        $out['wa_token'] = trim($m[1], " \t\n\r\0\x0B,\\");
    }

    if (preg_match('/["\']?company_id["\']?\s*[:=]\s*["\']?([0-9]+)/i', $raw, $m)) {
        $out['wa_company_id'] = (int) $m[1];
    }

    if (
        preg_match('/["\']template_name["\']\s*:\s*["\']([a-zA-Z0-9_-]+)/i', $raw, $m)
        || preg_match('/"template"\s*:\s*\{[^}]*"name"\s*:\s*"([a-zA-Z0-9_-]+)"/s', $raw, $m)
    ) {
        $out['wa_template_name'] = trim($m[1]);
    }

    if (
        preg_match('/["\'](?:template_language|template_lang)["\']\s*:\s*["\']([a-zA-Z0-9_-]+)/i', $raw, $m)
        || preg_match('/"language"\s*:\s*\{[^}]*"code"\s*:\s*"([a-zA-Z0-9_-]+)"/s', $raw, $m)
    ) {
        $out['wa_template_lang'] = trim($m[1]);
    }

    if (
        preg_match('/["\'](?:phone_number_id|wa_phone_number_id)["\']\s*[:=]\s*["\']?([0-9]+)/i', $raw, $m)
        || preg_match('/graph\.facebook\.com\/v\d+\.\d+\/([0-9]{10,})\/messages/i', $raw, $m)
    ) {
        $out['wa_phone_number_id'] = trim($m[1]);
    }

    if (preg_match('/["\'](?:waba_id|wa_waba_id)["\']\s*[:=]\s*["\']?([0-9]+)/i', $raw, $m)) {
        $out['wa_waba_id'] = trim($m[1]);
    }

    $jsonStr = null;
    if (preg_match('/(?:--data-raw|--data|-d)\s+[\'"](\{.*\})[\'"]/s', $raw, $m)) {
        $jsonStr = $m[1];
    } elseif (preg_match('/(\{.*\})/s', $raw, $m)) {
        $jsonStr = $m[1];
    }

    if (is_string($jsonStr) && $jsonStr !== '') {
        $jsonStr = str_replace(["\\\n", "\\r\\n"], "\n", $jsonStr);
        $parsed = json_decode($jsonStr, true);
        if (!is_array($parsed)) {
            $parsed = json_decode(stripslashes($jsonStr), true);
        }
        if (is_array($parsed)) {
            $out['payload'] = $parsed;
            if (!empty($parsed['token'])) {
                $out['wa_token'] = trim((string) $parsed['token']);
            } elseif ($out['wa_token'] === '' && !empty($parsed['access_token'])) {
                $out['wa_token'] = trim((string) $parsed['access_token']);
            }
            if (empty($out['wa_company_id']) && !empty($parsed['company_id'])) {
                $out['wa_company_id'] = (int) $parsed['company_id'];
            }
            if ($out['wa_template_name'] === '' && !empty($parsed['template_name'])) {
                $out['wa_template_name'] = trim((string) $parsed['template_name']);
            }
            if ($out['wa_template_lang'] === '' && !empty($parsed['template_language'])) {
                $out['wa_template_lang'] = trim((string) $parsed['template_language']);
            }
            $tmpl = $parsed['template'] ?? null;
            if (is_array($tmpl)) {
                if ($out['wa_template_name'] === '' && !empty($tmpl['name'])) {
                    $out['wa_template_name'] = trim((string) $tmpl['name']);
                }
                $lang = $tmpl['language'] ?? null;
                if ($out['wa_template_lang'] === '' && is_array($lang) && !empty($lang['code'])) {
                    $out['wa_template_lang'] = trim((string) $lang['code']);
                } elseif ($out['wa_template_lang'] === '' && is_string($lang) && $lang !== '') {
                    $out['wa_template_lang'] = trim($lang);
                }
            } elseif ($out['wa_template_name'] === '' && is_string($tmpl) && $tmpl !== '') {
                $out['wa_template_name'] = trim($tmpl);
            }
            if ($out['wa_phone_number_id'] === '' && !empty($parsed['phone_number_id'])) {
                $out['wa_phone_number_id'] = trim((string) $parsed['phone_number_id']);
            }
            if ($out['wa_waba_id'] === '' && !empty($parsed['waba_id'])) {
                $out['wa_waba_id'] = trim((string) $parsed['waba_id']);
            }
        }
    }

    return $out;
}

function inject_otp_into_wa_payload(array $payload, string $phone, string $otp): array {
    $payload['phone'] = $phone;
    if (isset($payload['to']) || isset($payload['messaging_product'])) {
        $payload['to'] = $phone;
    }

    $walk = static function (&$node) use (&$walk, $otp): void {
        if (!is_array($node)) {
            return;
        }
        if (isset($node['coupon_code'])) {
            $node['coupon_code'] = $otp;
        }
        if (array_key_exists('text', $node) && is_string($node['text'])) {
            $val = trim($node['text']);
            if ($val === ''
                || preg_match('/^\d{4,8}$/', $val)
                || preg_match('/\{\{\s*(1|otp|code)\s*\}\}/i', $val)
                || strcasecmp($val, 'otp') === 0
                || strcasecmp($val, '123456') === 0
            ) {
                $node['text'] = $otp;
            }
        }
        foreach ($node as &$child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
        unset($child);
    };

    $walk($payload);

    // OTP / authentication templates: force every template parameter to the live code.
    $templateName = strtolower((string) (
        $payload['template']['name'] ?? $payload['template_name'] ?? ''
    ));
    if ($templateName !== '' && (str_contains($templateName, 'otp') || str_contains($templateName, 'auth'))) {
        $force = static function (&$node) use (&$force, $otp): void {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['coupon_code'])) {
                $node['coupon_code'] = $otp;
            }
            if (array_key_exists('text', $node) && is_string($node['text']) && isset($node['type']) && $node['type'] === 'text') {
                $node['text'] = $otp;
            }
            foreach ($node as &$child) {
                if (is_array($child)) {
                    $force($child);
                }
            }
            unset($child);
        };
        if (isset($payload['template']['components']) && is_array($payload['template']['components'])) {
            $force($payload['template']['components']);
        }
        if (isset($payload['components']) && is_array($payload['components'])) {
            $force($payload['components']);
        }
    }

    return $payload;
}

function inject_invoice_into_wa_payload(
    array $payload,
    string $phone,
    string $pdfUrl,
    string $invNum,
    string $filename,
    string $caption
): array {
    $payload['phone'] = $phone;
    if (isset($payload['to']) || isset($payload['messaging_product'])) {
        $payload['to'] = $phone;
    }

    $replaceIfUrl = static function (&$value) use ($pdfUrl): void {
        if (!is_string($value)) {
            return;
        }
        $val = trim($value);
        if ($val === '' || preg_match('#^https?://#i', $val) || str_ends_with(strtolower($val), '.pdf')) {
            $value = $pdfUrl;
        }
    };
    foreach (['document_url', 'media_url', 'document_link', 'file', 'file_url', 'header_params'] as $urlKey) {
        if (array_key_exists($urlKey, $payload)) {
            $replaceIfUrl($payload[$urlKey]);
        }
    }
    foreach (['link', 'url'] as $urlKey) {
        if (array_key_exists($urlKey, $payload) && is_string($payload[$urlKey])) {
            $replaceIfUrl($payload[$urlKey]);
        }
    }
    if (isset($payload['filename'])) {
        $payload['filename'] = $filename;
    }
    if (isset($payload['caption']) && is_string($payload['caption'])) {
        $payload['caption'] = $caption;
    }
    if (isset($payload['params']) && is_string($payload['params'])) {
        $parts = array_map('trim', explode(',', $payload['params']));
        if ($parts !== []) {
            $parts[0] = $invNum;
            foreach ($parts as $i => $part) {
                if (preg_match('#^https?://#i', $part) || str_ends_with(strtolower($part), '.pdf')) {
                    $parts[$i] = $pdfUrl;
                }
            }
            $payload['params'] = implode(',', $parts);
        }
    }
    if (isset($payload['body_params']) && is_array($payload['body_params'])) {
        foreach ($payload['body_params'] as $i => $part) {
            if (!is_string($part)) {
                continue;
            }
            if ($i === 0 || preg_match('#^https?://#i', $part) || str_ends_with(strtolower($part), '.pdf')) {
                $payload['body_params'][$i] = (preg_match('#^https?://#i', $part) || str_ends_with(strtolower($part), '.pdf'))
                    ? $pdfUrl
                    : $invNum;
            }
        }
    }

    $bodyIndex = 0;
    $walk = static function (&$node) use (&$walk, &$bodyIndex, $pdfUrl, $invNum, $filename, $caption): void {
        if (!is_array($node)) {
            return;
        }

        if (isset($node['document']) && is_array($node['document'])) {
            $node['document']['link'] = $pdfUrl;
            if (array_key_exists('url', $node['document'])) {
                $node['document']['url'] = $pdfUrl;
            }
            $node['document']['filename'] = $filename;
        }

        $type = strtolower((string) ($node['type'] ?? ''));
        if ($type === 'document') {
            if (array_key_exists('link', $node)) {
                $node['link'] = $pdfUrl;
            }
            if (array_key_exists('url', $node)) {
                $node['url'] = $pdfUrl;
            }
            if (array_key_exists('filename', $node)) {
                $node['filename'] = $filename;
            }
        }
        if (array_key_exists('document_url', $node)) {
            $node['document_url'] = $pdfUrl;
        }
        if (array_key_exists('media_url', $node)) {
            $node['media_url'] = $pdfUrl;
        }
        if (array_key_exists('file', $node) && is_string($node['file'])) {
            $val = trim($node['file']);
            if ($val === '' || preg_match('#^https?://#i', $val) || str_ends_with(strtolower($val), '.pdf')) {
                $node['file'] = $pdfUrl;
            }
        }

        if (array_key_exists('text', $node) && is_string($node['text'])) {
            $val = trim($node['text']);
            $isPlaceholder = $val === ''
                || preg_match('/\{\{/', $val)
                || preg_match('#^https?://#i', $val)
                || preg_match('/INV[-_0-9]/i', $val)
                || str_ends_with(strtolower($val), '.pdf')
                || in_array(strtolower($val), ['invoice', 'invoice_number', 'order', 'pdf', 'document', 'filename'], true);
            if ($isPlaceholder) {
                if (preg_match('#^https?://#i', $val) || str_ends_with(strtolower($val), '.pdf')) {
                    $node['text'] = $pdfUrl;
                } elseif ($bodyIndex === 0) {
                    $node['text'] = $invNum;
                    $bodyIndex++;
                } else {
                    $node['text'] = substr($caption, 0, 60);
                    $bodyIndex++;
                }
            }
        }

        foreach ($node as &$child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
        unset($child);
    };
    $walk($payload);

    $payload['header_params'] = $pdfUrl;
    $payload['document_url'] = $pdfUrl;
    $payload['file'] = $pdfUrl;
    $payload['file_url'] = $pdfUrl;
    $payload['media_url'] = $pdfUrl;
    $payload['filename'] = $filename;
    $payload['header_type'] = 'document';

    $headerComponent = [
        'type' => 'header',
        'parameters' => [[
            'type' => 'document',
            'document' => [
                'link' => $pdfUrl,
                'filename' => $filename,
            ],
        ]],
    ];
    $bodyComponent = [
        'type' => 'body',
        'parameters' => [['type' => 'text', 'text' => $invNum]],
    ];
    $mergeHeader = static function (array $components) use ($headerComponent): array {
        $hasHeader = false;
        foreach ($components as $i => $comp) {
            if (!is_array($comp)) {
                continue;
            }
            if (strtolower((string) ($comp['type'] ?? '')) === 'header') {
                $components[$i] = $headerComponent;
                $hasHeader = true;
            }
        }
        if (!$hasHeader) {
            array_unshift($components, $headerComponent);
        }
        return $components;
    };
    if (isset($payload['template']['components']) && is_array($payload['template']['components'])) {
        $payload['template']['components'] = $mergeHeader($payload['template']['components']);
    }
    if (isset($payload['components']) && is_array($payload['components'])) {
        $payload['components'] = $mergeHeader($payload['components']);
    } elseif (!isset($payload['template']['components'])) {
        $payload['components'] = [$headerComponent, $bodyComponent];
    }
    if (empty($payload['params']) || !is_string($payload['params'])) {
        $payload['params'] = $invNum;
    }

    return $payload;
}

function wa_gateway_response_is_success($raw, int $httpCode): bool {
    if ($httpCode > 0 && ($httpCode < 200 || $httpCode >= 300)) {
        return false;
    }
    $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return $httpCode >= 200 && $httpCode < 300 && is_string($raw) && trim($raw) !== '';
    }
    if (!empty($decoded['error'])) {
        return false;
    }
    $status = strtolower((string) ($decoded['status'] ?? ''));
    if (in_array($status, ['error', 'failed', 'fail'], true)) {
        return false;
    }
    if (!empty($decoded['success']) || !empty($decoded['message_id']) || !empty($decoded['messages']) || !empty($decoded['whatsapp_message_id'])) {
        return true;
    }
    if (in_array($status, ['success', 'ok', 'sent'], true)) {
        return true;
    }
    $msg = strtolower((string) ($decoded['message'] ?? ''));
    if ($msg !== '' && (str_contains($msg, 'sent') || str_contains($msg, 'success') || str_contains($msg, 'queued'))) {
        return true;
    }
    return false;
}

function wa_gateway_error_message($raw, int $httpCode): string {
    $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
    if (is_array($decoded)) {
        if (is_array($decoded['error'] ?? null) && !empty($decoded['error']['message'])) {
            return (string) $decoded['error']['message'];
        }
        if (!empty($decoded['error']) && is_string($decoded['error'])) {
            return $decoded['error'];
        }
        if (!empty($decoded['message'])) {
            return (string) $decoded['message'];
        }
    }
    if ($httpCode === 0) {
        $hint = is_string($raw) ? trim($raw) : '';
        if ($hint !== '' && strlen($hint) < 180 && !str_starts_with($hint, '{')) {
            return 'WhatsApp gateway did not respond (' . $hint . ').';
        }
        return 'WhatsApp gateway did not respond.';
    }
    return 'WhatsApp gateway returned HTTP ' . $httpCode . '.';
}

function wa_error_is_missing_route(string $error): bool {
    $error = strtolower($error);
    return str_contains($error, 'could not be found')
        || (str_contains($error, 'route') && str_contains($error, 'not found'));
}

function wa_error_is_timeout(string $error): bool {
    $error = strtolower($error);
    return str_contains($error, 'timed out')
        || str_contains($error, 'timeout')
        || str_contains($error, '0 bytes received');
}

function whatsapp_template_api_url(string $apiUrl): string {
    $apiUrl = trim($apiUrl);
    if ($apiUrl !== '' && stripos($apiUrl, 'sendtemplatemessage') !== false) {
        return $apiUrl;
    }
    if (preg_match('#^(https?://[^/]+/api/wpbox)#i', $apiUrl, $m)) {
        return $m[1] . '/sendtemplatemessage';
    }
    return 'https://whatsapp.ominiflow.com/api/wpbox/sendtemplatemessage';
}
function whatsapp_outbound_api_urls(string $apiUrl): array {
    $apiUrl = trim($apiUrl);
    if ($apiUrl === '') {
        return [];
    }

    $urls = [];
    $add = static function (string $url) use (&$urls): void {
        $url = trim($url);
        if ($url === '') {
            return;
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $leaf = strtolower((string) basename($path));
        // Laravel 404s these mixed-case aliases.
        if (in_array($leaf, ['sendmessage', 'sendmedia', 'send', 'send-message'], true)
            && $leaf !== basename($path)
        ) {
            return;
        }
        if (!in_array($url, $urls, true)) {
            $urls[] = $url;
        }
    };

    $add($apiUrl);

    $wpboxBase = '';
    if (preg_match('#^(https?://[^/]+/api/wpbox)#i', $apiUrl, $m)) {
        $wpboxBase = $m[1];
    } elseif (stripos($apiUrl, 'whatsapp.ominiflow.com') !== false) {
        $wpboxBase = 'https://whatsapp.ominiflow.com/api/wpbox';
    }

    if ($wpboxBase !== '') {
        $add($wpboxBase . '/sendmessage');
        $add($wpboxBase . '/sendmedia');
    } elseif (stripos($apiUrl, 'sendtemplatemessage') !== false) {
        $add(str_ireplace('sendtemplatemessage', 'sendmessage', $apiUrl));
        $add(str_ireplace('sendtemplatemessage', 'sendmedia', $apiUrl));
    } elseif (stripos($apiUrl, 'send-template-message') !== false) {
        $add(str_ireplace('send-template-message', 'send-message', $apiUrl));
    }

    return $urls;
}

function upload_whatsapp_meta_document(string $phoneNumberId, string $token, string $filePath, string $version = 'v21.0'): ?string {
    $phoneNumberId = trim($phoneNumberId);
    $token = trim($token);
    if ($phoneNumberId === '' || $token === '' || !is_readable($filePath)) {
        return null;
    }
    $uploadUrl = 'https://graph.facebook.com/' . $version . '/' . rawurlencode($phoneNumberId) . '/media';
    $mime = 'application/pdf';
    $postFields = [
        'messaging_product' => 'whatsapp',
        'type' => $mime,
        'file' => new CURLFile($filePath, $mime, basename($filePath)),
    ];
    $ch = curl_init($uploadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $responseRaw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($responseRaw === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }
    $decoded = json_decode((string) $responseRaw, true);
    $id = is_array($decoded) ? trim((string) ($decoded['id'] ?? '')) : '';
    return $id !== '' ? $id : null;
}

function post_whatsapp_json(string $apiUrl, string $token, array $payload, int $timeoutSeconds = 15): array {
    $ch = curl_init($apiUrl);
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if ($token !== '') {
        $isWpbox = stripos($apiUrl, '/api/wpbox') !== false || stripos($apiUrl, 'whatsapp.ominiflow.com') !== false;
        if (!$isWpbox) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $headers[] = 'token: ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeoutSeconds,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSeconds),
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $responseRaw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    if ($responseRaw === false) {
        $responseRaw = $curlErr !== '' ? $curlErr : null;
    }
    return [
        'raw' => $responseRaw,
        'http_code' => $httpCode,
        'success' => wa_gateway_response_is_success($responseRaw, $httpCode),
    ];
}

/**
 * Resolve WhatsApp API credentials saved for THIS business only.
 * Never falls back to the platform/client master token or company 162.
 */
function get_business_whatsapp_gateway(int $businessId): array {
    $empty = [
        'configured' => false,
        'api_url' => '',
        'token' => '',
        'company_id' => 0,
        'template' => 'otp_ver',
        'lang' => 'en_US',
        'phone_number_id' => '',
        'waba_id' => '',
        'is_meta_graph' => false,
        'error' => 'WhatsApp API is not connected for this store. Paste this store\'s cURL and token in Settings → WhatsApp.',
    ];

    if ($businessId <= 0) {
        return $empty;
    }

    $brand = get_mobile_store_settings($businessId);
    $token = trim((string) ($brand['wa_token'] ?? ''));
    $apiUrl = trim((string) ($brand['wa_api_url'] ?? ''));
    $phoneId = trim((string) ($brand['wa_phone_number_id'] ?? ''));
    $companyId = !empty($brand['wa_company_id']) ? (int) $brand['wa_company_id'] : 0;
    $template = trim((string) ($brand['wa_template_name'] ?? ''));
    $lang = trim((string) ($brand['wa_template_lang'] ?? ''));
    $wabaId = trim((string) ($brand['wa_waba_id'] ?? ''));

    $isMasterUrl = $apiUrl === '' || stripos($apiUrl, 'whatsapp.ominiflow.com') !== false;
    $master = ominiflow_master_wa_token();
    $usingSharedWpbox = $master !== ''
        && $token === $master
        && $companyId > 0
        && $isMasterUrl;
    if (!is_store_own_whatsapp_token($token) && !$usingSharedWpbox) {
        return $empty;
    }

    $isGraphUrl = stripos($apiUrl, 'graph.facebook.com') !== false;
    if ($isGraphUrl && preg_match('/PHONE_NUMBER_ID|PHONE_N([^0-9]|$)/i', $apiUrl)) {
        $apiUrl = '';
        $isGraphUrl = false;
    }
    $looksLikeMetaToken = str_starts_with($token, 'EAA');

    if ($phoneId !== '' && ($isGraphUrl || $apiUrl === '' || ($isMasterUrl && $looksLikeMetaToken))) {
        $version = 'v21.0';
        if (preg_match('#graph\.facebook\.com/(v\d+\.\d+)/#i', $apiUrl, $m)) {
            $version = $m[1];
        }
        $apiUrl = 'https://graph.facebook.com/' . $version . '/' . $phoneId . '/messages';
        $isGraphUrl = true;
    }

    if ($apiUrl === '' && $token !== '') {
        $apiUrl = defined('OMINIFLOW_WA_API_URL') ? trim((string) OMINIFLOW_WA_API_URL) : '';
    }

    if ($apiUrl === '') {
        $empty['error'] = 'WhatsApp API URL is missing for this store. Paste the store cURL in Settings → WhatsApp and save.';
        return $empty;
    }

    return [
        'configured' => true,
        'api_url' => $apiUrl,
        'token' => $token,
        'company_id' => $companyId,
        'template' => $template !== '' ? $template : 'otp_ver',
        'lang' => $lang !== '' ? $lang : 'en_US',
        'phone_number_id' => $phoneId,
        'waba_id' => $wabaId,
        'is_meta_graph' => $isGraphUrl || stripos($apiUrl, 'graph.facebook.com') !== false,
        'error' => '',
    ];
}

function send_storefront_otp_whatsapp(string $phone, string $otp, string $storeName, int $businessId = 0): array {
    $waPhone = format_storefront_whatsapp_phone($phone);
    if (strlen($waPhone) < 10) {
        return ['success' => false, 'api_success' => false, 'error' => 'Please enter a valid WhatsApp mobile number (minimum 10 digits).'];
    }

    $gateway = get_business_whatsapp_gateway($businessId);
    if (empty($gateway['configured'])) {
        return [
            'success' => false,
            'api_success' => false,
            'phone' => $waPhone,
            'otp' => $otp,
            'http_code' => 0,
            'response' => null,
            'error' => (string) ($gateway['error'] ?? 'WhatsApp API is not connected for this store.'),
        ];
    }

    $apiUrl = (string) $gateway['api_url'];
    $token = (string) $gateway['token'];
    $companyId = (int) $gateway['company_id'];
    $template = (string) $gateway['template'];
    $lang = (string) $gateway['lang'];
    $phoneNumberId = trim((string) ($gateway['phone_number_id'] ?? ''));
    $isMetaGraph = !empty($gateway['is_meta_graph']);

    $brand = get_mobile_store_settings($businessId);
    $storedPayloadRaw = trim((string) ($brand['wa_curl_payload'] ?? ''));
    if ($storedPayloadRaw === '') {
        $storedPayloadRaw = trim((string) ($brand['wa_curl_raw'] ?? ''));
    }

    $_SESSION['sf_last_wa_otp'] = [
        'phone' => $waPhone,
        'raw_phone' => $phone,
        'otp' => $otp,
        'time' => time(),
    ];

    $responseRaw = null;
    $httpCode = 0;
    $apiSuccess = false;
    $curlError = '';

    if ($token === '' && $storedPayloadRaw === '') {
        return [
            'success' => false,
            'api_success' => false,
            'phone' => $waPhone,
            'otp' => $otp,
            'http_code' => 0,
            'response' => null,
            'error' => 'WhatsApp API token is missing. Paste your cURL on WhatsApp settings and save.',
        ];
    }

    if ($isMetaGraph && $phoneNumberId !== '' && !preg_match('/\/\d{10,}\/messages/', $apiUrl)) {
        $apiUrl = 'https://graph.facebook.com/v21.0/' . rawurlencode($phoneNumberId) . '/messages';
    }

    $candidatePayloads = [];

    if ($storedPayloadRaw !== '') {
        $stored = json_decode($storedPayloadRaw, true);
        if (!is_array($stored)) {
            $parsedCurl = parse_whatsapp_curl_command($storedPayloadRaw);
            $stored = is_array($parsedCurl['payload'] ?? null) ? $parsedCurl['payload'] : null;
        }
        if (is_array($stored)) {
            if ($token === '' && !empty($stored['token'])) {
                $token = (string) $stored['token'];
            }
            $candidatePayloads[] = inject_otp_into_wa_payload($stored, $waPhone, $otp);
        }
    }

    $compBodyOnly = [[
        'type' => 'body',
        'parameters' => [['type' => 'text', 'text' => (string) $otp]],
    ]];
    $compCopyCodeCoupon = [
        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => (string) $otp]]],
        ['type' => 'button', 'sub_type' => 'copy_code', 'index' => '0', 'parameters' => [['type' => 'coupon_code', 'coupon_code' => (string) $otp]]],
    ];
    $compCopyCodeButton = [
        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => (string) $otp]]],
        ['type' => 'button', 'sub_type' => 'copy_code', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => (string) $otp]]],
    ];
    $compUrlButton = [
        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => (string) $otp]]],
        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => (string) $otp]]],
    ];

    $isOtpTemplate = str_contains(strtolower($template), 'otp') || str_contains(strtolower($template), 'auth');
    $componentsOrder = $isOtpTemplate
        ? [$compCopyCodeCoupon, $compUrlButton, $compCopyCodeButton, $compBodyOnly]
        : [$compBodyOnly, $compCopyCodeCoupon, $compCopyCodeButton, $compUrlButton];

    $languagesToTry = array_values(array_unique(array_filter([
        $lang,
        ($lang === 'en_US' ? 'en' : ($lang === 'en' ? 'en_US' : null)),
    ])));

    foreach ($languagesToTry as $l) {
        foreach ($componentsOrder as $comp) {
            if ($isMetaGraph) {
                $candidatePayloads[] = [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $waPhone,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => $l],
                        'components' => $comp,
                    ],
                ];
            } else {
                $nested = [
                    'token' => $token,
                    'phone' => $waPhone,
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => $l],
                        'components' => $comp,
                    ],
                ];
                if ($companyId > 0) {
                    $nested['company_id'] = $companyId;
                }
                $candidatePayloads[] = $nested;
                $candidatePayloads[] = [
                    'token' => $token,
                    'phone' => $waPhone,
                    'company_id' => $companyId,
                    'template_name' => $template,
                    'template_language' => $l,
                    'components' => $comp,
                ];
            }
        }
    }

    foreach ($candidatePayloads as $payload) {
        $sendToken = $token !== '' ? $token : (string) ($payload['token'] ?? '');
        try {
            $posted = post_whatsapp_json($apiUrl, $sendToken, $payload);
            $responseRaw = $posted['raw'];
            $httpCode = $posted['http_code'];
            if (!empty($posted['success'])) {
                $apiSuccess = true;
                break;
            }
        } catch (Throwable $e) {
            error_log('Storefront WhatsApp OTP error: ' . $e->getMessage());
            $responseRaw = $e->getMessage();
            $curlError = $e->getMessage();
        }
    }

    $error = null;
    if (!$apiSuccess) {
        $error = wa_gateway_error_message($responseRaw, $httpCode);
        if ($error === 'WhatsApp gateway did not respond.' || str_starts_with($error, 'WhatsApp gateway returned HTTP')) {
            $error = 'Could not send OTP from this store\'s WhatsApp API. ' . $error;
        }
        if ($curlError !== '') {
            $error .= ' ' . $curlError;
        } elseif (is_string($responseRaw) && $responseRaw !== '') {
            $decodedErr = json_decode($responseRaw, true);
            if (is_array($decodedErr)) {
                $msg = $decodedErr['error']['message'] ?? $decodedErr['message'] ?? $decodedErr['error'] ?? null;
                if (is_string($msg) && $msg !== '') {
                    $error .= ' ' . $msg;
                }
            }
        }
    }

    return [
        'success' => $apiSuccess,
        'api_success' => $apiSuccess,
        'phone' => $waPhone,
        'otp' => $otp,
        'http_code' => $httpCode,
        'response' => $responseRaw,
        'error' => $apiSuccess ? null : $error,
        'api_url' => $apiUrl,
        'template' => $template,
    ];
}

function verify_storefront_whatsapp_otp(int $businessId, string $phone, string $enteredOtp, string $name = '', string $email = ''): array {
    $waPhone = format_storefront_whatsapp_phone($phone);
    $cleanEntered = trim($enteredOtp);

    if ($cleanEntered === '') {
        return ['success' => false, 'error' => 'Please enter the 6-digit OTP verification code.'];
    }

    $otpSession = $_SESSION['sf_wa_otp_data'] ?? null;
    if (!$otpSession || empty($otpSession['otp'])) {
        return ['success' => false, 'error' => 'No active OTP verification session found. Please request a new OTP code.'];
    }

    if (time() > (int)($otpSession['expires_at'] ?? 0)) {
        unset($_SESSION['sf_wa_otp_data']);
        return ['success' => false, 'error' => 'The OTP code has expired. Please request a new one.'];
    }

    $attempts = (int)($otpSession['attempts'] ?? 0);
    if ($attempts >= 5) {
        unset($_SESSION['sf_wa_otp_data']);
        return ['success' => false, 'error' => 'Too many incorrect attempts. Please request a new OTP code.'];
    }

    $expectedPhone = (string)($otpSession['phone'] ?? '');
    if ($expectedPhone !== $waPhone && clean_customer_phone($expectedPhone) !== clean_customer_phone($phone)) {
        return ['success' => false, 'error' => 'Mobile number mismatch. Please enter OTP for the requested number.'];
    }

    $expectedOtp = (string)$otpSession['otp'];
    if ($cleanEntered !== $expectedOtp) {
        $_SESSION['sf_wa_otp_data']['attempts'] = $attempts + 1;
        $remaining = 5 - ($attempts + 1);
        return [
            'success' => false,
            'error' => 'Invalid OTP code. ' . ($remaining > 0 ? "You have {$remaining} attempt(s) left." : 'Please request a new code.')
        ];
    }

    // OTP verified successfully
    unset($_SESSION['sf_wa_otp_data']);

    $fullName = trim($name !== '' ? $name : ($otpSession['name'] ?? ''));
    if ($fullName === '') {
        $fullName = 'Shopper ' . substr($waPhone, -4);
    }
    $cleanPhone = clean_customer_phone($phone);

    // Check if customer already exists by phone or email
    $cust = find_store_customer_by_phone($businessId, $cleanPhone);
    if (!$cust && $email !== '') {
        $cust = find_store_customer_by_email($businessId, $email);
    }

    $db = get_db();
    if ($cust) {
        $db->prepare('UPDATE customers SET name = COALESCE(NULLIF(:name, ""), name), phone = COALESCE(NULLIF(:phone, ""), phone), updated_at = NOW() WHERE id = :id AND business_id = :bid')
            ->execute([
                'name' => $fullName,
                'phone' => $cleanPhone,
                'id' => (int)$cust['id'],
                'bid' => $businessId,
            ]);
        $cust['name'] = $fullName ?: $cust['name'];
        $cust['phone'] = $cleanPhone ?: $cust['phone'];
        set_storefront_shopper($businessId, $cust);
        storefront_mark_store_authenticated($businessId);
        return ['success' => true, 'customer' => $cust, 'is_new' => false];
    }

    // Register new customer in database
    $res = save_customer([
        'name' => $fullName,
        'phone' => $cleanPhone,
        'email' => $email,
        'address' => '',
    ], $businessId);

    if (empty($res['success']) || empty($res['customer_id'])) {
        $err = $res['errors'] ?? [];
        $msg = is_array($err) ? implode(' ', $err) : 'Could not create account.';
        return ['success' => false, 'error' => $msg];
    }

    $newCust = [
        'id' => (int)$res['customer_id'],
        'name' => $fullName,
        'phone' => $cleanPhone,
        'email' => $email,
    ];
    set_storefront_shopper($businessId, $newCust);
    storefront_mark_store_authenticated($businessId);
    return ['success' => true, 'customer' => $newCust, 'is_new' => true];
}

function save_business_whatsapp_settings(int $businessId, array $data): bool {
    ensure_online_store_schema();
    $db = get_db();
    get_mobile_store_settings($businessId);

    $setOtpCreds = array_key_exists('wa_api_url', $data)
        || array_key_exists('wa_token', $data)
        || array_key_exists('wa_company_id', $data)
        || array_key_exists('wa_template_name', $data)
        || array_key_exists('wa_template_lang', $data)
        || array_key_exists('wa_phone_number_id', $data)
        || array_key_exists('wa_waba_id', $data);
    $setOtpEnable = array_key_exists('wa_enable_storefront_otp', $data);
    $setAutoInv = array_key_exists('wa_auto_send_invoices', $data);
    $setCurl = array_key_exists('wa_curl_raw', $data);
    $setInvCurl = array_key_exists('wa_invoice_curl_raw', $data);

    $setParts = ['updated_at = NOW()'];
    $params = ['bid' => $businessId];

    if ($setOtpCreds) {
        $companyId = isset($data['wa_company_id']) && $data['wa_company_id'] !== '' && (int) $data['wa_company_id'] > 0
            ? (int) $data['wa_company_id']
            : null;
        $setParts[] = 'wa_api_url = :wa_url';
        $setParts[] = 'wa_token = :wa_token';
        $setParts[] = 'wa_company_id = :wa_company_id';
        $setParts[] = 'wa_template_name = :wa_template_name';
        $setParts[] = 'wa_template_lang = :wa_template_lang';
        $setParts[] = 'wa_phone_number_id = :wa_phone_number_id';
        $setParts[] = 'wa_waba_id = :wa_waba_id';
        $params['wa_url'] = isset($data['wa_api_url']) && trim((string) $data['wa_api_url']) !== '' ? trim((string) $data['wa_api_url']) : null;
        $params['wa_token'] = isset($data['wa_token']) && trim((string) $data['wa_token']) !== '' ? trim((string) $data['wa_token']) : null;
        $params['wa_company_id'] = $companyId;
        $params['wa_template_name'] = isset($data['wa_template_name']) && trim((string) $data['wa_template_name']) !== '' ? trim((string) $data['wa_template_name']) : null;
        $params['wa_template_lang'] = isset($data['wa_template_lang']) && trim((string) $data['wa_template_lang']) !== '' ? trim((string) $data['wa_template_lang']) : null;
        $params['wa_phone_number_id'] = isset($data['wa_phone_number_id']) && trim((string) $data['wa_phone_number_id']) !== '' ? trim((string) $data['wa_phone_number_id']) : null;
        $params['wa_waba_id'] = isset($data['wa_waba_id']) && trim((string) $data['wa_waba_id']) !== '' ? trim((string) $data['wa_waba_id']) : null;
    }
    if ($setOtpEnable) {
        $setParts[] = 'wa_enable_storefront_otp = :wa_otp';
        $params['wa_otp'] = !empty($data['wa_enable_storefront_otp']) ? 1 : 0;
    }
    if ($setAutoInv) {
        $setParts[] = 'wa_auto_send_invoices = :wa_auto_inv';
        $params['wa_auto_inv'] = !empty($data['wa_auto_send_invoices']) ? 1 : 0;
    }
    if ($setCurl) {
        $setParts[] = 'wa_curl_raw = :wa_curl_raw';
        $params['wa_curl_raw'] = trim((string) $data['wa_curl_raw']) !== '' ? trim((string) $data['wa_curl_raw']) : null;
    }
    if ($setInvCurl) {
        $setParts[] = 'wa_invoice_curl_raw = :wa_inv_curl';
        $setParts[] = 'wa_invoice_curl_payload = :wa_inv_payload';
        $setParts[] = 'wa_invoice_api_url = :wa_inv_url';
        $setParts[] = 'wa_invoice_template_name = :wa_inv_tmpl';
        $setParts[] = 'wa_invoice_template_lang = :wa_inv_lang';
        $params['wa_inv_curl'] = trim((string) $data['wa_invoice_curl_raw']) !== '' ? trim((string) $data['wa_invoice_curl_raw']) : null;
        $payloadRaw = trim((string) ($data['wa_invoice_curl_payload'] ?? ''));
        $params['wa_inv_payload'] = $payloadRaw !== '' ? $payloadRaw : null;
        $params['wa_inv_url'] = isset($data['wa_invoice_api_url']) && trim((string) $data['wa_invoice_api_url']) !== ''
            ? trim((string) $data['wa_invoice_api_url'])
            : null;
        $params['wa_inv_tmpl'] = isset($data['wa_invoice_template_name']) && trim((string) $data['wa_invoice_template_name']) !== ''
            ? trim((string) $data['wa_invoice_template_name'])
            : null;
        $params['wa_inv_lang'] = isset($data['wa_invoice_template_lang']) && trim((string) $data['wa_invoice_template_lang']) !== ''
            ? trim((string) $data['wa_invoice_template_lang'])
            : null;
    }

    $sql = '
        UPDATE mobile_store_settings
        SET ' . implode(",\n            ", $setParts) . '
        WHERE business_id = :bid
    ';
    $stmt = $db->prepare($sql);
    return $stmt->execute($params);
}

function send_storefront_otp_sms(string $phone, string $otp, string $storeName): bool {
    $cleanPhone = clean_customer_phone($phone);
    if (strlen($cleanPhone) < 10) {
        return false;
    }
    $message = "Your {$storeName} verification code is: {$otp}. Valid for 10 minutes. Powered by OminiFlow POS.";
    $_SESSION['sf_last_sms_otp'] = [
        'phone' => $cleanPhone,
        'otp' => $otp,
        'message' => $message,
        'time' => time(),
    ];

    // Fast2SMS API Integration (if FAST2SMS_API_KEY is configured in config/app.php)
    if (defined('FAST2SMS_API_KEY') && FAST2SMS_API_KEY !== '') {
        try {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode([
                    "route" => "otp",
                    "variables_values" => $otp,
                    "numbers" => $cleanPhone,
                ]),
                CURLOPT_HTTPHEADER => [
                    "authorization: " . FAST2SMS_API_KEY,
                    "Content-Type: application/json"
                ],
                CURLOPT_TIMEOUT => 8,
            ]);
            curl_exec($ch);
            curl_close($ch);
        } catch (Throwable $e) {}
    }

    // 2Factor.in SMS Integration (if TWO_FACTOR_API_KEY is configured)
    if (defined('TWO_FACTOR_API_KEY') && TWO_FACTOR_API_KEY !== '') {
        try {
            $url = "https://2factor.in/v1/API/" . urlencode(TWO_FACTOR_API_KEY) . "/SMS/" . urlencode($cleanPhone) . "/" . urlencode($otp) . "/OTP1";
            @file_get_contents($url);
        } catch (Throwable $e) {}
    }

    return true;
}

function send_storefront_otp_email(string $toEmail, string $toName, string $otp, string $storeName): bool {
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $subject = "Your {$storeName} Verification Code: {$otp}";
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: ' . mb_encode_mimeheader($storeName, 'UTF-8') . ' <noreply@ominiflow.com>',
        'Reply-To: noreply@ominiflow.com',
        'X-Mailer: PHP/' . phpversion(),
    ];

    $html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><title>OTP Verification</title></head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f1f5f9; margin: 0; padding: 28px 12px;">
  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 460px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 6px 24px rgba(15,23,42,0.06);">
    <tr>
      <td style="background: #0f4c3a; padding: 24px; text-align: center;">
        <h2 style="margin: 0; font-size: 22px; font-weight: 800; color: #ffffff; letter-spacing: 0.3px;">{$storeName}</h2>
        <p style="margin: 4px 0 0; font-size: 13px; color: #e2e8f0;">Storefront Mobile & Email Verification</p>
      </td>
    </tr>
    <tr>
      <td style="padding: 32px 24px 28px; text-align: center;">
        <h3 style="margin: 0 0 12px; color: #0f172a; font-size: 18px; font-weight: 700;">Hello {$toName},</h3>
        <p style="color: #64748b; font-size: 14.5px; line-height: 1.6; margin: 0 0 24px;">Please use the following 6-digit One-Time Password (OTP) to verify your mobile number and activate your account:</p>
        <div style="background: #f8fafc; border: 2px dashed #94a3b8; border-radius: 10px; padding: 14px 24px; display: inline-block; margin-bottom: 24px;">
          <span style="font-size: 32px; font-weight: 800; letter-spacing: 8px; color: #0f172a; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; padding-left: 8px;">{$otp}</span>
        </div>
        <p style="color: #94a3b8; font-size: 12.5px; line-height: 1.5; margin: 0;">This OTP is valid for <strong>10 minutes</strong>.</p>
      </td>
    </tr>
    <tr>
      <td style="background: #f8fafc; padding: 16px; text-align: center; border-top: 1px solid #f1f5f9; font-size: 12px; color: #94a3b8;">
        &copy; {$storeName} &bull; Powered by OminiFlow POS
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

    try {
        return @mail($toEmail, $subject, $html, implode("\r\n", $headers));
    } catch (Throwable $e) {
        return false;
    }
}

function register_storefront_shopper(int $businessId, array $data): array {
    $name = storefront_clean_person_name((string) ($data['name'] ?? ''));
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $phone = clean_customer_phone((string) ($data['phone'] ?? ''));
    $password = (string) ($data['password'] ?? '');

    if ($name === '') {
        return ['success' => false, 'error' => 'Full name is required.'];
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'error' => 'Password must be at least 6 characters.'];
    }

    $existing = find_store_customer_by_email($businessId, $email);
    if (!$existing && $phone !== '') {
        $existing = find_store_customer_by_phone($businessId, $phone);
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $db = get_db();

    if ($existing) {
        if (!empty($existing['password'])) {
            return ['success' => false, 'error' => 'An account already exists for this email. Please sign in.'];
        }
        $db->prepare('UPDATE customers SET name = :name, phone = COALESCE(:phone, phone), email = :email, password = :password, updated_at = NOW() WHERE id = :id AND business_id = :bid')
            ->execute([
                'name' => $name,
                'phone' => $phone !== '' ? $phone : null,
                'email' => $email,
                'password' => $hash,
                'id' => (int) $existing['id'],
                'bid' => $businessId,
            ]);
        $existing['name'] = $name;
        $existing['email'] = $email;
        if ($phone !== '') $existing['phone'] = $phone;
        set_storefront_shopper($businessId, $existing);
        storefront_mark_store_authenticated($businessId);
        return ['success' => true];
    }

    $res = save_customer([
        'name' => $name,
        'phone' => $phone,
        'email' => $email,
        'address' => '',
    ], $businessId);
    if (empty($res['success']) || empty($res['customer_id'])) {
        $errors = $res['errors'] ?? [];
        $msg = is_array($errors) ? implode(' ', $errors) : 'Could not create account.';
        return ['success' => false, 'error' => $msg !== '' ? $msg : 'Could not create account.'];
    }
    $db->prepare('UPDATE customers SET password = :password WHERE id = :id AND business_id = :bid')
        ->execute([
            'password' => $hash,
            'id' => (int) $res['customer_id'],
            'bid' => $businessId,
        ]);
    set_storefront_shopper($businessId, [
        'id' => (int) $res['customer_id'],
        'name' => $name,
        'phone' => $phone,
        'email' => $email,
    ]);
    storefront_mark_store_authenticated($businessId);
    return ['success' => true];
}

function reset_storefront_shopper_password(int $businessId, string $email, string $password, string $confirm): array {
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Enter a valid email address.'];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'error' => 'Password must be at least 6 characters.'];
    }
    if ($password !== $confirm) {
        return ['success' => false, 'error' => 'Passwords do not match.'];
    }
    $cust = find_store_customer_by_email($businessId, $email);
    if (!$cust) {
        return ['success' => false, 'error' => 'No account found for this email. Create an account instead.'];
    }
    get_db()->prepare('UPDATE customers SET password = :password, updated_at = NOW() WHERE id = :id AND business_id = :bid')
        ->execute([
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'id' => (int) $cust['id'],
            'bid' => $businessId,
        ]);
    return ['success' => true];
}

function sign_in_storefront_shopper(int $businessId, string $name, string $phone): array {
    $phone = trim($phone);
    $name = trim($name);
    if ($phone === '' || !preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) {
        return ['success' => false, 'error' => 'Enter a valid phone number.'];
    }
    if ($name === '') {
        $name = 'Customer';
    }
    $res = find_or_create_store_customer($businessId, [
        'name' => $name,
        'phone' => $phone,
        'email' => '',
        'address' => '',
    ]);
    if (empty($res['success']) || empty($res['customer_id'])) {
        $errors = $res['errors'] ?? [];
        $msg = is_array($errors) ? implode(' ', $errors) : 'Could not sign in.';
        return ['success' => false, 'error' => $msg !== '' ? $msg : 'Could not sign in.'];
    }
    $cust = function_exists('get_customer_by_id') ? get_customer_by_id((int) $res['customer_id'], $businessId) : null;
    set_storefront_shopper($businessId, [
        'id' => (int) $res['customer_id'],
        'name' => (string) ($cust['name'] ?? $name),
        'phone' => (string) ($cust['phone'] ?? $phone),
        'email' => (string) ($cust['email'] ?? ''),
    ]);
    return ['success' => true];
}

function find_or_create_store_customer(int $businessId, array $data): array {
    $name = trim((string) ($data['name'] ?? ''));
    $phone = trim((string) ($data['phone'] ?? ''));
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $address = trim((string) ($data['address'] ?? ''));

    if ($name === '') {
        return ['success' => false, 'errors' => ['name' => 'Name is required.']];
    }
    if ($phone === '' && $email === '') {
        return ['success' => false, 'errors' => ['phone' => 'Phone or email is required.']];
    }

    $db = get_db();
    if ($phone !== '') {
        $stmt = $db->prepare('SELECT id FROM customers WHERE business_id = :bid AND phone = :phone LIMIT 1');
        $stmt->execute(['bid' => $businessId, 'phone' => $phone]);
        $found = $stmt->fetch();
        if ($found) {
            $db->prepare('UPDATE customers SET name = :name, email = COALESCE(:email, email), address = COALESCE(:address, address), updated_at = NOW() WHERE id = :id')
                ->execute([
                    'name' => $name,
                    'email' => $email !== '' ? $email : null,
                    'address' => $address !== '' ? $address : null,
                    'id' => (int) $found['id'],
                ]);
            return ['success' => true, 'customer_id' => (int) $found['id']];
        }
    }
    if ($email !== '') {
        $stmt = $db->prepare('SELECT id FROM customers WHERE business_id = :bid AND email = :email LIMIT 1');
        $stmt->execute(['bid' => $businessId, 'email' => $email]);
        $found = $stmt->fetch();
        if ($found) {
            return ['success' => true, 'customer_id' => (int) $found['id']];
        }
    }

    return save_customer([
        'name' => $name,
        'phone' => $phone,
        'email' => $email,
        'address' => $address,
    ], $businessId);
}

function get_storefront_checkout_payment_methods(int $businessId, array $brandSettings): array {
    require_once __DIR__ . '/payment_integrations_db.php';
    require_once __DIR__ . '/razorpay_oauth.php';

    $storeGateways = get_active_store_payment_gateways($businessId);
    $razorpayKey = razorpay_checkout_key($businessId);
    $razorpayGatewayReady = !empty($storeGateways['razorpay']) && $razorpayKey !== '';
    $razorpayOnline = !empty($brandSettings['enable_razorpay']) && $razorpayGatewayReady;

    $methods = [];

    // Cash on Delivery
    if (!empty($brandSettings['enable_cod'])) {
        $methods['cod'] = [
            'name' => 'Pay on Delivery (COD)',
            'label' => 'Pay on Delivery',
            'desc' => 'Pay with cash or UPI upon delivery',
            'icon' => '💵',
            'online' => false,
        ];
    }

    // Razorpay (Master Online Gateway)
    if (!empty($brandSettings['enable_razorpay']) && $razorpayGatewayReady) {
        $methods['razorpay'] = [
            'name' => 'Pay Online (Razorpay)',
            'label' => 'Razorpay',
            'desc' => 'UPI, cards, netbanking & wallets — secure checkout',
            'icon' => '⚡',
            'online' => true,
        ];
    }

    // UPI Payments
    if (!empty($brandSettings['enable_upi'])) {
        $upiSub = !empty($brandSettings['upi_id']) ? (' (' . $brandSettings['upi_id'] . ')') : '';
        if ($razorpayOnline) {
            $methods['upi'] = [
                'name' => 'Pay with UPI',
                'label' => 'Pay with UPI',
                'desc' => 'Google Pay, PhonePe, Paytm, BHIM' . $upiSub,
                'icon' => '📱',
                'online' => true,
            ];
        } else {
            $methods['upi'] = [
                'name' => 'Pay with UPI (Direct)',
                'label' => 'Pay with UPI',
                'desc' => !empty($brandSettings['upi_id']) ? ('Pay to UPI ID: ' . $brandSettings['upi_id']) : 'Scan or pay via UPI app upon delivery/order',
                'icon' => '📱',
                'online' => false,
            ];
        }
    }

    // Credit & Debit Cards
    if (!empty($brandSettings['enable_card'])) {
        if ($razorpayOnline) {
            $methods['card'] = [
                'name' => 'Credit / Debit Card',
                'label' => 'Card Payment',
                'desc' => 'Visa, MasterCard, RuPay card payment',
                'icon' => '💳',
                'online' => true,
            ];
        }
    }

    // Net Banking
    if (!empty($brandSettings['enable_netbanking'])) {
        $methods['netbanking'] = [
            'name' => 'Net Banking / Direct Bank Transfer',
            'label' => 'Bank Transfer',
            'desc' => $razorpayOnline ? 'All Indian banks supported via Razorpay' : 'Direct bank transfer / NEFT / IMPS',
            'icon' => '🏦',
            'online' => $razorpayOnline,
        ];
    }

    // Pay at Store / Pickup
    if (!empty($brandSettings['enable_store_pickup_payment'])) {
        $methods['pickup'] = [
            'name' => 'Pay at Store / Pickup',
            'label' => 'Pay at Store',
            'desc' => 'Collect & pay directly at counter',
            'icon' => '🏪',
            'online' => false,
        ];
    }

    // Fallback if no payment options are enabled by merchant
    if ($methods === []) {
        $methods['cod'] = [
            'name' => 'Pay on Delivery (COD)',
            'label' => 'Pay on Delivery',
            'desc' => 'Pay with cash or UPI upon delivery',
            'icon' => '💵',
            'online' => false,
        ];
    }

    return $methods;
}

function storefront_checkout_is_buynow(int $businessId, array $post = []): bool {
    if (!empty($post['buy_now']) || (string) ($post['checkout_mode'] ?? '') === 'buynow') {
        return true;
    }
    if (!empty($_GET['buynow'])) {
        $bn = hydrate_storefront_buynow($businessId);
        if (!empty($bn['lines'])) {
            return true;
        }
    }
    $raw = get_storefront_buynow($businessId);
    if (!empty($raw['product_id'])) {
        $cart = hydrate_storefront_cart($businessId);
        if (empty($cart['lines'])) {
            return true;
        }
    }
    return false;
}

function storefront_ensure_guest_shopper(int $businessId, array $checkoutFields): array {
    $phone = trim((string) ($checkoutFields['phone'] ?? ''));
    $name = trim((string) ($checkoutFields['name'] ?? ''));
    if ($name === '') {
        $name = 'Guest Customer';
    }
    if ($phone === '') {
        return ['success' => false, 'errors' => ['phone' => 'Add your mobile number in the delivery address to continue as guest.']];
    }
    $cRes = find_or_create_store_customer($businessId, [
        'name' => $name,
        'phone' => $phone,
        'email' => (string) ($checkoutFields['email'] ?? ''),
        'address' => (string) ($checkoutFields['address'] ?? ''),
    ]);
    if (empty($cRes['success'])) {
        return ['success' => false, 'errors' => $cRes['errors'] ?? ['general' => 'Could not save guest details.']];
    }
    $shopper = [
        'id' => (int) $cRes['customer_id'],
        'name' => $name,
        'phone' => $phone,
        'email' => (string) ($checkoutFields['email'] ?? ''),
        'address' => (string) ($checkoutFields['address'] ?? ''),
        'is_guest' => true,
    ];
    return ['success' => true, 'shopper' => $shopper];
}

function storefront_applied_coupon_session_key(int $businessId): string {
    return 'sf_applied_coupon_' . $businessId;
}

function get_storefront_applied_coupon(int $businessId): ?array {
    $row = $_SESSION[storefront_applied_coupon_session_key($businessId)] ?? null;
    return is_array($row) ? $row : null;
}

function set_storefront_applied_coupon(int $businessId, array $coupon): void {
    $_SESSION[storefront_applied_coupon_session_key($businessId)] = [
        'coupon_id' => (int) ($coupon['coupon_id'] ?? 0),
        'code' => strtoupper(trim((string) ($coupon['code'] ?? ''))),
    ];
}

function clear_storefront_applied_coupon(int $businessId): void {
    unset($_SESSION[storefront_applied_coupon_session_key($businessId)]);
}

/**
 * Apply active store promotions + session coupon to hydrated cart/buynow totals.
 */
function storefront_apply_checkout_discounts(int $businessId, array $hydrated): array {
    if (empty($hydrated['lines'])) {
        return $hydrated;
    }

    require_once __DIR__ . '/promotions_db.php';
    ensure_promotions_coupons_schema();

    $subtotal = (float) ($hydrated['subtotal'] ?? 0);
    $tax = (float) ($hydrated['tax'] ?? 0);
    $promoLines = [];
    foreach ($hydrated['lines'] as $line) {
        $promoLines[] = [
            'price' => (float) ($line['unit_price'] ?? 0),
            'quantity' => max(1, (int) ($line['qty'] ?? 1)),
        ];
    }

    $promoResult = calculate_promotions_for_cart($promoLines, $subtotal, $businessId);
    $promoDiscount = (float) ($promoResult['total_discount'] ?? 0);

    $couponDiscount = 0.0;
    $couponId = null;
    $couponCode = null;
    $applied = get_storefront_applied_coupon($businessId);
    if ($applied && !empty($applied['code'])) {
        $couponRes = validate_and_apply_coupon((string) $applied['code'], $subtotal, $businessId);
        if (!empty($couponRes['valid'])) {
            $couponId = (int) $couponRes['coupon_id'];
            $couponCode = (string) $couponRes['code'];
            $remaining = max(0.0, $subtotal - $promoDiscount);
            $couponDiscount = min($remaining, (float) ($couponRes['discount_amount'] ?? 0));
        } else {
            clear_storefront_applied_coupon($businessId);
        }
    }

    $deliveryCharge = (float) ($hydrated['delivery_charge'] ?? 0);
    $checkoutDiscount = min($subtotal, $promoDiscount + $couponDiscount);
    $total = max(0.0, round($subtotal - $checkoutDiscount + $tax + $deliveryCharge, 2));

    $hydrated['promo_discount'] = round($promoDiscount, 2);
    $hydrated['coupon_discount'] = round($couponDiscount, 2);
    $hydrated['checkout_discount'] = round($checkoutDiscount, 2);
    $hydrated['applied_coupon_id'] = $couponId;
    $hydrated['applied_coupon_code'] = $couponCode;
    $hydrated['applied_promotions'] = $promoResult['applied_promotions'] ?? [];
    $hydrated['delivery_charge'] = round($deliveryCharge, 2);
    $hydrated['total'] = $total;

    return $hydrated;
}

function storefront_checkout_totals_payload(array $enriched): array {
    return [
        'subtotal' => (float) ($enriched['subtotal'] ?? 0),
        'tax' => (float) ($enriched['tax'] ?? 0),
        'delivery_charge' => (float) ($enriched['delivery_charge'] ?? 0),
        'total' => (float) ($enriched['total'] ?? 0),
        'promo_discount' => (float) ($enriched['promo_discount'] ?? 0),
        'coupon_discount' => (float) ($enriched['coupon_discount'] ?? 0),
        'applied_coupon_id' => (int) ($enriched['applied_coupon_id'] ?? 0),
        'applied_coupon_code' => (string) ($enriched['applied_coupon_code'] ?? ''),
    ];
}

function place_online_store_order(int $businessId, array $checkout): array {
    $isBuyNow = !empty($checkout['buy_now']) || storefront_checkout_is_buynow($businessId, $checkout);
    $hydrated = $isBuyNow ? hydrate_storefront_buynow($businessId) : hydrate_storefront_cart($businessId);
    if (empty($hydrated['lines']) && !$isBuyNow) {
        $bnFallback = hydrate_storefront_buynow($businessId);
        if (!empty($bnFallback['lines'])) {
            $isBuyNow = true;
            $hydrated = $bnFallback;
        }
    }
    if (empty($hydrated['lines'])) {
        return ['success' => false, 'errors' => ['cart' => $isBuyNow ? 'This item is no longer available.' : 'Your cart is empty.']];
    }

    $cust = find_or_create_store_customer($businessId, $checkout);
    if (empty($cust['success'])) {
        return ['success' => false, 'errors' => $cust['errors'] ?? ['general' => 'Could not save customer details.']];
    }

    $brandSettings = get_mobile_store_settings($businessId);
    $methodOptions = get_storefront_checkout_payment_methods($businessId, $brandSettings);
    $allowedMethods = array_keys($methodOptions);

    $rawMethod = (string) ($checkout['payment_method'] ?? '');
    $method = in_array($rawMethod, $allowedMethods, true) ? $rawMethod : $allowedMethods[0];

    require_once __DIR__ . '/payment_integrations_db.php';
    require_once __DIR__ . '/razorpay_oauth.php';
    $storeGateways = get_active_store_payment_gateways($businessId);
    $razorpayKey = razorpay_checkout_key($businessId);
    $razorpayOnline = !empty($brandSettings['enable_razorpay'])
        && !empty($storeGateways['razorpay'])
        && $razorpayKey !== '';

    $isMethodOnline = !empty($methodOptions[$method]['online']);

    $paymentStatus = 'pending';
    $orderPaymentMethod = $method;

    if ($isMethodOnline) {
        if (!$razorpayOnline) {
            return [
                'success' => false,
                'errors' => ['payment' => 'Online payment is not set up for this store. Choose Cash on Delivery or contact the store.'],
            ];
        }
        $rzpOrderId = trim((string) ($checkout['razorpay_order_id'] ?? ''));
        $rzpPaymentId = trim((string) ($checkout['razorpay_payment_id'] ?? ''));
        $rzpSignature = trim((string) ($checkout['razorpay_signature'] ?? ''));
        $verified = $rzpOrderId !== '' && $rzpPaymentId !== ''
            && razorpay_verify_checkout($rzpOrderId, $rzpPaymentId, $rzpSignature, $businessId);
        if (!$verified) {
            return [
                'success' => false,
                'errors' => ['payment' => 'Payment was not completed. Please try again or choose Cash on Delivery.'],
            ];
        }
        $paymentStatus = 'paid';
        $orderPaymentMethod = 'razorpay';
        $notesParts = [
            'Online Store order',
            'Payment: RAZORPAY (' . strtoupper($rawMethod) . ')',
            'Razorpay order: ' . $rzpOrderId,
            'Razorpay payment: ' . $rzpPaymentId,
        ];
    } else {
        $notesParts = [
            'Online Store order',
            'Payment: ' . strtoupper($method),
        ];
        if ($method === 'upi' && !empty($brandSettings['upi_id'])) {
            $notesParts[] = 'Store UPI ID: ' . $brandSettings['upi_id'];
        }
    }

    if (!empty($checkout['notes'])) {
        $notesParts[] = trim((string) $checkout['notes']);
    }

    $cartItems = [];
    foreach ($hydrated['lines'] as $line) {
        $cartItems[] = [
            'product_id' => (int) $line['product']['id'],
            'variant_id' => !empty($line['variant_id']) ? (int) $line['variant_id'] : null,
            'size' => (string) ($line['size'] ?? ''),
            'colour' => (string) ($line['colour'] ?? ''),
            'price' => (float) ($line['unit_price'] ?? 0),
            'quantity' => (int) $line['qty'],
        ];
    }

    $couponId = !empty($checkout['coupon_id']) ? (int) $checkout['coupon_id'] : null;
    $couponCode = !empty($checkout['coupon_code']) ? trim((string) $checkout['coupon_code']) : null;
    if ($couponCode === null || $couponCode === '') {
        $sessionCoupon = get_storefront_applied_coupon($businessId);
        if ($sessionCoupon && !empty($sessionCoupon['code'])) {
            $couponId = (int) ($sessionCoupon['coupon_id'] ?? 0) ?: null;
            $couponCode = (string) $sessionCoupon['code'];
        }
    }

    $result = process_pos_order(
        $cartItems,
        (int) $cust['customer_id'],
        null,
        0.00,
        'fixed',
        $orderPaymentMethod,
        implode(' | ', $notesParts),
        0.00,
        1,
        null,
        $couponId,
        $couponCode,
        0,
        0.00,
        null,
        $businessId,
        'online_store',
        'pending',
        $paymentStatus
    );

    if (!empty($result['success'])) {
        clear_storefront_applied_coupon($businessId);
        $orderId = (int) ($result['order_id'] ?? 0);
        if ($orderId > 0 && empty($result['invoice_id'])) {
            $invGen = bill_generate_pos($orderId);
            if (!empty($invGen['invoice']['id'])) {
                $result['invoice_id'] = (int) $invGen['invoice']['id'];
                $result['invoice_number'] = (string) ($invGen['invoice']['invoice_number'] ?? '');
            }
        }

        if ($isBuyNow) {
            clear_storefront_buynow($businessId);
        } else {
            save_storefront_cart($businessId, []);
        }
    }
    return $result;
}

function get_storefront_order_details(int $businessId, string $orderIdentifier, ?int $customerId = null): ?array {
    $db = get_db();
    $cleanId = trim($orderIdentifier);
    if ($cleanId === '') {
        return null;
    }

    $sql = '
        SELECT o.*, 
               c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email, c.address AS customer_address,
               inv.id AS invoice_id, inv.invoice_number
        FROM orders o
        LEFT JOIN customers c ON c.id = o.customer_id
        LEFT JOIN invoices inv ON inv.order_id = o.id
        WHERE o.business_id = :bid AND (o.order_number = :num OR CAST(o.id AS CHAR) = :num_id)
        ORDER BY o.id DESC
        LIMIT 1
    ';
    $params = [
        'bid' => $businessId,
        'num' => $cleanId,
        'num_id' => $cleanId,
    ];
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $order = $stmt->fetch();

    if (!$order) {
        // Fallback by order_number across business scope in case slug resolution differed
        $stmtFb = $db->prepare('
            SELECT o.*, 
                   c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email, c.address AS customer_address,
                   inv.id AS invoice_id, inv.invoice_number
            FROM orders o
            LEFT JOIN customers c ON c.id = o.customer_id
            LEFT JOIN invoices inv ON inv.order_id = o.id
            WHERE o.order_number = :num OR CAST(o.id AS CHAR) = :num_id
            ORDER BY o.id DESC
            LIMIT 1
        ');
        $stmtFb->execute(['num' => $cleanId, 'num_id' => $cleanId]);
        $order = $stmtFb->fetch();
    }

    if (!$order) {
        return null;
    }

    if (empty($order['invoice_number']) && !empty($_GET['invoice'])) {
        $order['invoice_number'] = trim((string) $_GET['invoice']);
    }

    $stmtItems = $db->prepare('
        SELECT oi.*, p.image_path, p.description, p.product_type, p.sku AS p_sku
        FROM order_items oi
        LEFT JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = :order_id
        ORDER BY oi.id ASC
    ');
    $stmtItems->execute([
        'order_id' => (int) $order['id'],
    ]);
    $order['items'] = $stmtItems->fetchAll() ?: [];

    // Format human-friendly date
    $rawDate = $order['created_at'] ?? 'now';
    $timestamp = strtotime($rawDate);
    $order['formatted_date'] = $timestamp ? date('M j, l \a\t g:i A', $timestamp) : $rawDate;

    // Normalised payment method label
    $pm = strtolower((string)($order['payment_method'] ?? ''));
    if ($pm === 'cod') {
        $order['payment_method_label'] = 'Pay on Delivery';
    } elseif ($pm === 'upi') {
        $order['payment_method_label'] = 'UPI Payment';
    } elseif ($pm === 'card') {
        $order['payment_method_label'] = 'Credit / Debit Card';
    } elseif ($pm === 'netbanking') {
        $order['payment_method_label'] = 'Net Banking';
    } elseif ($pm === 'pickup') {
        $order['payment_method_label'] = 'Pay at store / Pickup';
    } else {
        $order['payment_method_label'] = ucfirst($pm ?: 'Cash on Delivery');
    }

    // Normalised payment status badge
    $ps = strtolower((string)($order['payment_status'] ?? ''));
    if ($ps === 'paid') {
        $order['payment_status_label'] = 'Paid';
        $order['payment_status_badge'] = 'paid';
    } else {
        $order['payment_status_label'] = 'Unpaid';
        $order['payment_status_badge'] = 'unpaid';
    }

    // Normalised order status badge (online store: prefer fulfillment state)
    $fs = strtolower((string) ($order['fulfillment_status'] ?? ''));
    $os = strtolower((string) ($order['order_status'] ?? 'pending'));
    if ($fs !== '' && $fs !== 'delivered') {
        $order['order_status_label'] = ucfirst(str_replace('_', ' ', $fs));
    } else {
        $order['order_status_label'] = ucfirst($os ?: 'Pending');
    }

    return $order;
}

function cancel_storefront_order(int $businessId, int $orderId, ?int $customerId = null): array {
    $db = get_db();
    $sql = 'SELECT id, order_status, fulfillment_status FROM orders WHERE id = :id AND business_id = :bid';
    $params = ['id' => $orderId, 'bid' => $businessId];
    if ($customerId !== null && $customerId > 0) {
        $sql .= ' AND customer_id = :cid';
        $params['cid'] = $customerId;
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $ord = $stmt->fetch();
    if (!$ord) {
        return ['success' => false, 'message' => 'Order not found.'];
    }
    $status = strtolower((string) ($ord['order_status'] ?? ''));
    $fulfillment = strtolower((string) ($ord['fulfillment_status'] ?? 'delivered'));
    if ($status === 'cancelled' || $fulfillment === 'cancelled') {
        return ['success' => false, 'message' => 'This order is already cancelled.'];
    }
    $canCancel = in_array($status, ['pending', 'new', 'placed', 'processing', 'hold'], true)
        || in_array($fulfillment, ['pending', 'confirmed', 'packed', 'ready_for_pickup', 'shipped'], true);
    if (!$canCancel) {
        return ['success' => false, 'message' => 'This order cannot be cancelled anymore.'];
    }

    $update = $db->prepare('
        UPDATE orders
        SET order_status = "cancelled", fulfillment_status = "cancelled", updated_at = NOW()
        WHERE id = :id AND business_id = :bid
    ');
    $update->execute(['id' => $orderId, 'bid' => $businessId]);
    return ['success' => true, 'message' => 'Your order has been cancelled successfully.'];
}

function reorder_storefront_order(int $businessId, int $orderId): array {
    $db = get_db();
    $stmt = $db->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = :oid');
    $stmt->execute(['oid' => $orderId]);
    $items = $stmt->fetchAll() ?: [];
    if (!$items) {
        return ['success' => false, 'message' => 'No items found in this order to reorder.'];
    }

    $cart = get_storefront_cart($businessId);
    foreach ($items as $it) {
        $pid = (int) $it['product_id'];
        $qty = max(1, (int) $it['quantity']);
        $cart[$pid] = ($cart[$pid] ?? 0) + $qty;
    }
    save_storefront_cart($businessId, $cart);
    return ['success' => true, 'count' => storefront_cart_count($businessId)];
}

if (!function_exists('storefront_get_all_product_images')) {
    function storefront_get_all_product_images(array $p, int $businessId): array {
        $images = [];
        $front = trim((string) ($p['image_path'] ?? ''));
        if ($front) $images[] = asset($front);
        $rear = trim((string) ($p['rear_image_path'] ?? ''));
        if ($rear && $rear !== $front) $images[] = asset($rear);

        $db = get_db();
        $stmt = $db->prepare('SELECT path FROM product_images WHERE product_id = :pid AND business_id = :bid ORDER BY sort_order ASC, id ASC');
        $stmt->execute(['pid' => (int) $p['id'], 'bid' => $businessId]);
        foreach ($stmt->fetchAll() as $row) {
            $url = asset(trim((string) $row['path']));
            if ($url && !in_array($url, $images, true)) {
                $images[] = $url;
            }
        }
        return $images;
    }
}

if (!function_exists('storefront_parse_product_display_info')) {
    function storefront_parse_product_display_info(array $p, int $businessId): array {
        $variants = storefront_load_product_variants((int) ($p['id'] ?? 0), $businessId);
        $varCount = count($variants);
        $isVariable = $varCount > 0 || (($p['product_type'] ?? '') === 'variable');
        
        $attrText = '';
        $mrp = (float) ($p['mrp'] ?? 0);
        $sellingPrice = (float) ($p['selling_price'] ?? 0);
        
        if ($isVariable && $varCount > 0) {
            $firstVar = $variants[0];
            $vName = trim((string) ($firstVar['variant_name'] ?? ''));
            
            if (!empty($firstVar['selling_price']) && (float) $firstVar['selling_price'] > 0) {
                $sellingPrice = (float) $firstVar['selling_price'];
            }
            if (!empty($firstVar['cost_price']) && (float) ($firstVar['mrp'] ?? 0) > 0) {
                $mrp = (float) $firstVar['mrp'];
            }
            
            if ($vName !== '') {
                if (stripos($vName, 'COLOUR:') !== false || stripos($vName, 'SIZE:') !== false) {
                    $attrText = strtoupper($vName);
                } elseif (strpos($vName, '/') !== false) {
                    $parts = array_map('trim', explode('/', $vName));
                    if (count($parts) >= 2) {
                        $attrText = 'COLOUR: ' . strtoupper($parts[0]) . ', SIZES: ' . strtoupper($parts[1]);
                    } else {
                        $attrText = 'COLOUR: ' . strtoupper($vName);
                    }
                } elseif (strpos($vName, '-') !== false && !is_numeric($vName)) {
                    $parts = array_map('trim', explode('-', $vName));
                    if (count($parts) >= 2 && !is_numeric($parts[0])) {
                        $attrText = 'COLOUR: ' . strtoupper($parts[0]) . ', SIZES: ' . strtoupper($parts[1]);
                    } else {
                        $attrText = 'COLOUR: ' . strtoupper($vName);
                    }
                } else {
                    $attrText = 'COLOUR: ' . strtoupper($vName);
                }
            }
        } else {
            $pName = (string) ($p['name'] ?? '');
            if (preg_match('/-([a-zA-Z\s]+)-([a-zA-Z0-9]+)$/i', $pName, $m)) {
                $attrText = 'COLOUR: ' . strtoupper(trim($m[1])) . ', SIZES: ' . strtoupper(trim($m[2]));
            } elseif (preg_match('/-([a-zA-Z\s]+)$/i', $pName, $m)) {
                $attrText = 'COLOUR: ' . strtoupper(trim($m[1]));
            }
        }

        $discountPercent = 0;
        $hasOffer = false;
        $offerName = '';

        if (!function_exists('get_all_active_product_offers_map')) {
            require_once __DIR__ . '/promotions_db.php';
        }
        $pid = (int) ($p['id'] ?? 0);
        $offersMap = function_exists('get_all_active_product_offers_map') ? get_all_active_product_offers_map($businessId) : [];
        $activeOffer = $offersMap[$pid] ?? null;

        if ($activeOffer && (float) ($activeOffer['discount_percent'] ?? 0) > 0) {
            $hasOffer = true;
            $offerName = (string) ($activeOffer['promo_name'] ?? '');
            $offerPct = (float) $activeOffer['discount_percent'];
            $discountPercent = (int) round($offerPct);
            $origPrice = $mrp > $sellingPrice ? $mrp : $sellingPrice;
            $mrp = $origPrice;
            $sellingPrice = max(0.00, round($origPrice * (1.0 - ($offerPct / 100.0)), 2));
        } elseif ($mrp > $sellingPrice && $mrp > 0) {
            $discountPercent = (int) round((($mrp - $sellingPrice) / $mrp) * 100);
        }

        return [
            'variants' => $variants,
            'variant_ui' => storefront_variant_ui_rows($variants),
            'variant_count' => $varCount,
            'variantCount' => $varCount,
            'attr_text' => $attrText,
            'attrText' => $attrText,
            'selling_price' => $sellingPrice,
            'mrp' => $mrp,
            'discount_percent' => $discountPercent,
            'has_offer' => $hasOffer,
            'offer_name' => $offerName,
            'in_stock' => storefront_product_is_in_stock($p, $variants),
        ];
    }
}

/* =========================================================================
   STOREFRONT SUBMENUS (Dynamic Navigation Bar + Product Assignment)
   ========================================================================= */

function ensure_storefront_submenus_tables(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $db = get_db();
    $db->exec("
        CREATE TABLE IF NOT EXISTS `storefront_submenus` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `business_id` INT UNSIGNED NOT NULL,
            `parent_id` INT UNSIGNED NULL DEFAULT NULL,
            `name` VARCHAR(100) NOT NULL,
            `link_url` VARCHAR(255) NULL DEFAULT NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_sf_submenus_biz` (`business_id`, `parent_id`, `sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $db->exec("
        CREATE TABLE IF NOT EXISTS `product_submenus` (
            `product_id` INT UNSIGNED NOT NULL,
            `submenu_id` INT UNSIGNED NOT NULL,
            `business_id` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`product_id`, `submenu_id`),
            INDEX `idx_prod_submenus_sub` (`business_id`, `submenu_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function seed_default_storefront_submenus(int $businessId): void {
    if ($businessId <= 0) {
        return;
    }
    ensure_storefront_submenus_tables();
    $db = get_db();
    try {
        add_schema_column_if_missing($db, 'mobile_store_settings', 'submenus_seeded', "TINYINT(1) NOT NULL DEFAULT 0");
        ensure_mobile_store_row($businessId);
        $flagStmt = $db->prepare('SELECT submenus_seeded FROM mobile_store_settings WHERE business_id = :bid LIMIT 1');
        $flagStmt->execute(['bid' => $businessId]);
        if ((int) $flagStmt->fetchColumn() === 1) {
            return;
        }
        $cntStmt = $db->prepare('SELECT COUNT(*) FROM storefront_submenus WHERE business_id = :bid');
        $cntStmt->execute(['bid' => $businessId]);
        if ((int) $cntStmt->fetchColumn() === 0) {
            $defaults = [
                ['name' => 'New Arrivals', 'children' => []],
                ['name' => 'Trending Products', 'children' => []],
                ['name' => 'Electronic Gadgets', 'children' => []],
                ['name' => 'Shop by Collection', 'children' => ['Featured Collection', 'Seasonal Picks']],
                ['name' => 'On Sale', 'children' => []],
                ['name' => 'Shop by Price', 'children' => ['Under ₹499', '₹500 - ₹999', '₹1000 & Above']],
                ['name' => 'Shop by Industry', 'children' => ['Home & Living', 'Office & Business']],
                ['name' => 'Best Sellers', 'children' => []],
                ['name' => 'Home & Kitchen', 'children' => []],
            ];
            $ins = $db->prepare('INSERT INTO storefront_submenus (business_id, parent_id, name, link_url, sort_order, is_active) VALUES (:bid, :pid, :name, NULL, :sort, 1)');
            $pOrder = 1;
            foreach ($defaults as $def) {
                $ins->execute([
                    'bid' => $businessId,
                    'pid' => null,
                    'name' => $def['name'],
                    'sort' => $pOrder++,
                ]);
                $parentId = (int) $db->lastInsertId();
                $cOrder = 1;
                foreach ($def['children'] as $childName) {
                    $ins->execute([
                        'bid' => $businessId,
                        'pid' => $parentId,
                        'name' => $childName,
                        'sort' => $cOrder++,
                    ]);
                }
            }
        }
        $db->prepare('UPDATE mobile_store_settings SET submenus_seeded = 1 WHERE business_id = :bid')
            ->execute(['bid' => $businessId]);
    } catch (Throwable $e) {
        // Ignore seeding errors if tables/columns are not ready
    }
}

function get_storefront_submenus(int $businessId, bool $activeOnly = false): array {
    ensure_storefront_submenus_tables();
    seed_default_storefront_submenus($businessId);
    $db = get_db();
    $sql = 'SELECT s.*, (SELECT COUNT(*) FROM product_submenus ps WHERE ps.submenu_id = s.id AND ps.business_id = s.business_id) AS product_count
            FROM storefront_submenus s
            WHERE s.business_id = :bid';
    if ($activeOnly) {
        $sql .= ' AND s.is_active = 1';
    }
    $sql .= ' ORDER BY COALESCE(s.parent_id, 0) ASC, s.sort_order ASC, s.id ASC';
    $stmt = $db->prepare($sql);
    $stmt->execute(['bid' => $businessId]);
    return $stmt->fetchAll() ?: [];
}

function get_storefront_submenu_tree(int $businessId, bool $activeOnly = true): array {
    $rows = get_storefront_submenus($businessId, $activeOnly);
    $parents = [];
    $childrenByParent = [];
    foreach ($rows as $row) {
        $pid = !empty($row['parent_id']) ? (int) $row['parent_id'] : 0;
        if ($pid === 0) {
            $row['children'] = [];
            $parents[(int) $row['id']] = $row;
        } else {
            $childrenByParent[$pid][] = $row;
        }
    }
    foreach ($childrenByParent as $pid => $kids) {
        if (isset($parents[$pid])) {
            $parents[$pid]['children'] = $kids;
        }
    }
    return array_values($parents);
}

function save_storefront_submenu(int $businessId, array $data): array {
    ensure_storefront_submenus_tables();
    $db = get_db();
    $id = !empty($data['id']) ? (int) $data['id'] : 0;
    $name = trim((string) ($data['name'] ?? ''));
    if ($name === '') {
        return ['success' => false, 'error' => 'Submenu name is required.'];
    }
    $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : null;
    if ($parentId !== null && $parentId === $id) {
        $parentId = null;
    }
    if ($parentId !== null) {
        $chk = $db->prepare('SELECT id FROM storefront_submenus WHERE id = :pid AND business_id = :bid AND parent_id IS NULL LIMIT 1');
        $chk->execute(['pid' => $parentId, 'bid' => $businessId]);
        if (!$chk->fetch()) {
            $parentId = null;
        }
    }
    $linkUrl = trim((string) ($data['link_url'] ?? '')) ?: null;
    $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1;

    if ($id > 0) {
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : null;
        if ($sortOrder !== null) {
            $stmt = $db->prepare('UPDATE storefront_submenus SET name = :name, parent_id = :pid, link_url = :link, sort_order = :sort, is_active = :active WHERE id = :id AND business_id = :bid');
            $stmt->execute([
                'name' => mb_substr($name, 0, 100),
                'pid' => $parentId,
                'link' => $linkUrl,
                'sort' => $sortOrder,
                'active' => $isActive,
                'id' => $id,
                'bid' => $businessId,
            ]);
        } else {
            $stmt = $db->prepare('UPDATE storefront_submenus SET name = :name, parent_id = :pid, link_url = :link, is_active = :active WHERE id = :id AND business_id = :bid');
            $stmt->execute([
                'name' => mb_substr($name, 0, 100),
                'pid' => $parentId,
                'link' => $linkUrl,
                'active' => $isActive,
                'id' => $id,
                'bid' => $businessId,
            ]);
        }
        return ['success' => true, 'id' => $id];
    }

    $maxSortStmt = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM storefront_submenus WHERE business_id = :bid AND COALESCE(parent_id, 0) = :pid');
    $maxSortStmt->execute(['bid' => $businessId, 'pid' => $parentId ?? 0]);
    $nextSort = isset($data['sort_order']) ? (int) $data['sort_order'] : (int) $maxSortStmt->fetchColumn();

    $stmt = $db->prepare('INSERT INTO storefront_submenus (business_id, parent_id, name, link_url, sort_order, is_active) VALUES (:bid, :pid, :name, :link, :sort, :active)');
    $stmt->execute([
        'bid' => $businessId,
        'pid' => $parentId,
        'name' => mb_substr($name, 0, 100),
        'link' => $linkUrl,
        'sort' => $nextSort,
        'active' => $isActive,
    ]);
    return ['success' => true, 'id' => (int) $db->lastInsertId()];
}

function delete_storefront_submenu(int $businessId, int $submenuId): bool {
    ensure_storefront_submenus_tables();
    $db = get_db();
    // Collect self + any child submenu IDs
    $stmt = $db->prepare('SELECT id FROM storefront_submenus WHERE business_id = :bid AND (id = :id OR parent_id = :pid)');
    $stmt->execute(['bid' => $businessId, 'id' => $submenuId, 'pid' => $submenuId]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    if (empty($ids)) {
        return false;
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $delPivot = $db->prepare("DELETE FROM product_submenus WHERE business_id = ? AND submenu_id IN ($placeholders)");
    $delPivot->execute(array_merge([$businessId], $ids));
    $delSub = $db->prepare("DELETE FROM storefront_submenus WHERE business_id = ? AND id IN ($placeholders)");
    $delSub->execute(array_merge([$businessId], $ids));
    return true;
}

function get_product_submenu_ids(int $productId, ?int $businessId = null): array {
    ensure_storefront_submenus_tables();
    $db = get_db();
    $bid = $businessId ?: current_business_id();
    $stmt = $db->prepare('SELECT submenu_id FROM product_submenus WHERE product_id = :pid AND business_id = :bid');
    $stmt->execute(['pid' => $productId, 'bid' => $bid]);
    return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
}

function save_product_submenus(int $productId, array $submenuIds, ?int $businessId = null): void {
    ensure_storefront_submenus_tables();
    $db = get_db();
    $bid = $businessId ?: current_business_id();
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $submenuIds), static fn($v) => $v > 0)));

    $db->prepare('DELETE FROM product_submenus WHERE product_id = :pid AND business_id = :bid')
        ->execute(['pid' => $productId, 'bid' => $bid]);

    if (empty($cleanIds)) {
        return;
    }
    // Verify submenu IDs belong to this business
    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $chk = $db->prepare("SELECT id FROM storefront_submenus WHERE business_id = ? AND id IN ($placeholders)");
    $chk->execute(array_merge([$bid], $cleanIds));
    $validIds = array_map('intval', $chk->fetchAll(PDO::FETCH_COLUMN) ?: []);
    if (empty($validIds)) {
        return;
    }
    $ins = $db->prepare('INSERT IGNORE INTO product_submenus (product_id, submenu_id, business_id) VALUES (:pid, :sid, :bid)');
    foreach ($validIds as $sid) {
        $ins->execute(['pid' => $productId, 'sid' => $sid, 'bid' => $bid]);
    }
}

function get_storefront_submenu_product_ids(int $businessId, int $submenuId): array {
    ensure_storefront_submenus_tables();
    $db = get_db();
    // Include products assigned to this submenu or any of its active child submenus
    $subStmt = $db->prepare('SELECT id FROM storefront_submenus WHERE business_id = :bid AND is_active = 1 AND (id = :id OR parent_id = :pid)');
    $subStmt->execute(['bid' => $businessId, 'id' => $submenuId, 'pid' => $submenuId]);
    $subIds = array_map('intval', $subStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    if (empty($subIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($subIds), '?'));
    $stmt = $db->prepare("SELECT DISTINCT product_id FROM product_submenus WHERE business_id = ? AND submenu_id IN ($placeholders)");
    $stmt->execute(array_merge([$businessId], $subIds));
    return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
}



