<?php
/**
 * HD Gîte Manager — Module générique de gestion & réservation de gîtes pour PrestaShop 1.7.x à 9.x.x.
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/HdGiteService.php';
require_once dirname(__FILE__) . '/classes/HdGiteQrCodeSvg.php';

class HdGiteManager extends Module
{
    const ROLE_OWNER = 'owner';
    const ROLE_CONCIERGE = 'concierge';

    const CONFIG_API_ENABLED = 'HDGITE_API_ENABLED';
    const CONFIG_API_TOKEN_HASH = 'HDGITE_API_TOKEN_HASH';
    const CONFIG_API_TOKEN_HINT = 'HDGITE_API_TOKEN_HINT';
    const CONFIG_API_CONCIERGE_HASH = 'HDGITE_API_CONCIERGE_TOKEN_HASH';
    const CONFIG_API_CONCIERGE_HINT = 'HDGITE_API_CONCIERGE_TOKEN_HINT';

    /** @var bool Prevent duplicate order card rendering when both legacy & modern admin order hooks fire */
    private static $adminOrderRendered = false;

    /** @var array|null One-time plain token + QR SVG displayed right after generation */
    private $generatedMobilePairing = null;

    public function __construct()
    {
        $this->name = 'hdgitemanager';
        $this->tab = 'front_office_features';
        $this->version = '1.3.0';
        $this->author = 'Hervé D';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array(
            'min' => '1.7.0.0',
            'max' => '9.99.99',
        );
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('HD Gîte Manager — Gestion & Réservation de Gîtes');
        $this->description = $this->l('Transformez PrestaShop (1.7 à 9.x) en vitrine et plateforme de réservation autonome pour un ou plusieurs gîtes : calendrier interactif, saisons, frais de ménage, taxe de séjour, options, verrou anti-double réservation et flux iCal.');
        $this->confirmUninstall = $this->l('Désinstaller HD Gîte Manager ? Les données de réservations en base seront conservées par sécurité.');
    }

    public function install()
    {
        $ok = parent::install()
            && $this->installDatabase()
            && $this->installDefaultConfig()
            && $this->installStarterData()
            && $this->installAdminTab()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayHome')
            && $this->registerHook('displayShoppingCartFooter')
            && $this->registerHook('displayCheckoutSummaryTop')
            && $this->registerHook('actionValidateOrder')
            && $this->registerHook('actionPaymentConfirmation')
            && $this->registerHook('actionOrderStatusPostUpdate')
            && $this->registerHook('actionAdminControllerSetMedia');

        if (!$ok) {
            return false;
        }

        // Modern dynamic pricing hook on PrestaShop >= 8.1 (1.7.x - 8.0.x uses cart-scoped SpecificPrice automatically)
        if (version_compare(_PS_VERSION_, '8.1.0', '>=')) {
            $this->registerHook('actionProductPriceCalculation');
        }

        // Order detail hook: displayAdminOrderMain (1.7.7+ / 8 / 9) + displayAdminOrder fallback (1.7.0 - 1.7.6)
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            $this->registerHook('displayAdminOrderMain');
        } else {
            $this->registerHook('displayAdminOrder');
        }

        return true;
    }

    public function uninstall()
    {
        $this->uninstallAdminTab();
        return parent::uninstall();
    }

    private function installDatabase()
    {
        $queries = array();

        $queries[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hdgite_lodging` (
            `id_lodging` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_product` INT UNSIGNED NOT NULL DEFAULT 0,
            `name` VARCHAR(160) NOT NULL,
            `subtitle` VARCHAR(255) NOT NULL DEFAULT "",
            `location` VARCHAR(180) NOT NULL DEFAULT "",
            `description` TEXT NULL,
            `amenities` TEXT NULL,
            `hero_image_url` VARCHAR(255) NOT NULL DEFAULT "",
            `base_price` DECIMAL(10,2) NOT NULL DEFAULT 120.00,
            `weekend_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `min_nights` INT UNSIGNED NOT NULL DEFAULT 2,
            `max_nights` INT UNSIGNED NOT NULL DEFAULT 28,
            `max_adults` INT UNSIGNED NOT NULL DEFAULT 6,
            `max_children` INT UNSIGNED NOT NULL DEFAULT 4,
            `max_guests` INT UNSIGNED NOT NULL DEFAULT 6,
            `cleaning_fee` DECIMAL(10,2) NOT NULL DEFAULT 60.00,
            `tourist_tax` DECIMAL(10,2) NOT NULL DEFAULT 1.50,
            `deposit_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `deposit_mode` VARCHAR(32) NOT NULL DEFAULT "none",
            `deposit_external_url` VARCHAR(255) NOT NULL DEFAULT "",
            `deposit_instructions` TEXT NULL,
            `checkin_time` VARCHAR(32) NOT NULL DEFAULT "16h00",
            `checkout_time` VARCHAR(32) NOT NULL DEFAULT "10h00",
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `position` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id_lodging`),
            KEY `idx_lodging_product` (`id_product`),
            KEY `idx_lodging_active` (`active`, `position`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

        $queries[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hdgite_season` (
            `id_season` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_lodging` INT UNSIGNED NOT NULL DEFAULT 0,
            `name` VARCHAR(120) NOT NULL,
            `date_start` DATE NOT NULL,
            `date_end` DATE NOT NULL,
            `price_per_night` DECIMAL(10,2) NOT NULL DEFAULT 120.00,
            `weekend_price` DECIMAL(10,2) NULL DEFAULT NULL,
            `min_nights` INT UNSIGNED NOT NULL DEFAULT 2,
            `priority` INT NOT NULL DEFAULT 10,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (`id_season`),
            KEY `idx_hdseason_dates` (`id_lodging`, `date_start`, `date_end`, `active`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

        $queries[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hdgite_extra` (
            `id_extra` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_lodging` INT UNSIGNED NOT NULL DEFAULT 0,
            `name` VARCHAR(150) NOT NULL,
            `description` VARCHAR(255) NOT NULL DEFAULT "",
            `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `pricing_type` VARCHAR(32) NOT NULL DEFAULT "per_stay",
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `position` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id_extra`),
            KEY `idx_hdextra_active` (`id_lodging`, `active`, `position`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

        $queries[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hdgite_reservation` (
            `id_reservation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_lodging` INT UNSIGNED NOT NULL,
            `id_cart` INT UNSIGNED NULL DEFAULT NULL,
            `id_order` INT UNSIGNED NULL DEFAULT NULL,
            `id_customer` INT UNSIGNED NULL DEFAULT NULL,
            `check_in` DATE NOT NULL,
            `check_out` DATE NOT NULL,
            `adults` INT UNSIGNED NOT NULL DEFAULT 2,
            `children` INT UNSIGNED NOT NULL DEFAULT 0,
            `nights` INT UNSIGNED NOT NULL DEFAULT 1,
            `nights_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `cleaning_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `tourist_tax` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `extras_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `extras_json` TEXT NULL,
            `total_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `deposit_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `deposit_mode` VARCHAR(32) NOT NULL DEFAULT "none",
            `deposit_status` VARCHAR(24) NOT NULL DEFAULT "none",
            `deposit_reference` VARCHAR(120) NOT NULL DEFAULT "",
            `deposit_retained_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `deposit_notes` TEXT NULL,
            `deposit_requested_at` DATETIME NULL DEFAULT NULL,
            `deposit_updated_at` DATETIME NULL DEFAULT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT "hold",
            `hold_expires_at` DATETIME NULL DEFAULT NULL,
            `reminder_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `last_reminder_at` DATETIME NULL DEFAULT NULL,
            `guest_name` VARCHAR(150) NULL DEFAULT NULL,
            `guest_email` VARCHAR(150) NULL DEFAULT NULL,
            `guest_phone` VARCHAR(50) NULL DEFAULT NULL,
            `notes` TEXT NULL,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_reservation`),
            KEY `idx_hdres_dates` (`id_lodging`, `check_in`, `check_out`, `status`),
            KEY `idx_hdres_cart` (`id_cart`),
            KEY `idx_hdres_order` (`id_order`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

        foreach ($queries as $sql) {
            if (!Db::getInstance()->execute($sql)) {
                return false;
            }
        }

        return true;
    }

    private function installDefaultConfig()
    {
        $token = function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid('hdgite', true));
        $defaults = array(
            'HDGITE_DISPLAY_ON_HOME' => '1',
            'HDGITE_ACCENT_COLOR' => '#3B5949',
            'HDGITE_SECONDARY_COLOR' => '#B86B4B',
            'HDGITE_HOLD_MINUTES' => '20',
            'HDGITE_PENDING_TIMEOUT_HOURS' => '72',
            'HDGITE_PENDING_AUTO_CANCEL_ORDER' => '1',
            'HDGITE_DEPOSIT_AUTO_REQUEST_DAYS' => '0',
            'HDGITE_API_ENABLED' => '1',
            'HDGITE_CONTACT_EMAIL' => (string) Configuration::get('PS_SHOP_EMAIL'),
            'HDGITE_CONTACT_PHONE' => '',
            'HDGITE_ICAL_TOKEN' => $token,
        );

        foreach ($defaults as $k => $v) {
            if (Configuration::get($k) === false) {
                Configuration::updateValue($k, $v);
            }
        }

        return true;
    }

    private function installStarterData()
    {
        $db = Db::getInstance();

        $lodgingCount = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hdgite_lodging`');
        if ($lodgingCount === 0) {
            $shopName = (string) (Configuration::get('PS_SHOP_NAME') ?: 'Mon Gîte de Charme');
            $productId = $this->createVirtualProductForLodging($shopName, 120.00);
            $db->insert('hdgite_lodging', array(
                'id_product' => (int) $productId,
                'name' => pSQL($shopName),
                'subtitle' => pSQL('Une parenthèse de calme et de confort pour vos séjours en toute autonomie'),
                'location' => pSQL('France — Modifiable dans le Back-Office'),
                'description' => pSQL("Bienvenue dans notre gîte.\n\nProfitez d'un hébergement chaleureux, tout équipé, idéal pour vos séjours en famille ou entre amis. Réservez directement en ligne au tarif direct, sans frais de plateforme."),
                'amenities' => pSQL("Wi-Fi haut débit\nCuisine entièrement équipée\nJardin & terrasse privée\nParking privé sur place\nArrivée autonome\nLinge de maison en option"),
                'hero_image_url' => '',
                'base_price' => 120.00,
                'weekend_price' => 140.00,
                'min_nights' => 2,
                'max_nights' => 28,
                'max_adults' => 6,
                'max_children' => 4,
                'max_guests' => 6,
                'cleaning_fee' => 60.00,
                'tourist_tax' => 1.50,
                'checkin_time' => '16h00',
                'checkout_time' => '10h00',
                'active' => 1,
                'position' => 1,
            ));
        }

        $seasonCount = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hdgite_season`');
        if ($seasonCount === 0) {
            $year = (int) date('Y');
            $nextYear = $year + 1;
            $db->insert('hdgite_season', array(
                'id_lodging' => 0,
                'name' => pSQL('Vacances de fin d’année'),
                'date_start' => $year . '-12-19',
                'date_end' => $nextYear . '-01-03',
                'price_per_night' => 165.00,
                'weekend_price' => 175.00,
                'min_nights' => 3,
                'priority' => 20,
                'active' => 1,
            ));
            $db->insert('hdgite_season', array(
                'id_lodging' => 0,
                'name' => pSQL('Haute saison été'),
                'date_start' => $nextYear . '-07-01',
                'date_end' => $nextYear . '-08-31',
                'price_per_night' => 170.00,
                'weekend_price' => 180.00,
                'min_nights' => 4,
                'priority' => 20,
                'active' => 1,
            ));
        }

        $extraCount = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hdgite_extra`');
        if ($extraCount === 0) {
            $db->insert('hdgite_extra', array(
                'id_lodging' => 0,
                'name' => pSQL('Linge de lit & serviettes'),
                'description' => pSQL('Lits faits à l’arrivée + jeu de serviettes par voyageur'),
                'price' => 15.00,
                'pricing_type' => 'per_person',
                'active' => 1,
                'position' => 1,
            ));
            $db->insert('hdgite_extra', array(
                'id_lodging' => 0,
                'name' => pSQL('Kit bébé (lit parapluie & chaise haute)'),
                'description' => pSQL('Installé dans le gîte pour toute la durée du séjour'),
                'price' => 10.00,
                'pricing_type' => 'per_stay',
                'active' => 1,
                'position' => 2,
            ));
            $db->insert('hdgite_extra', array(
                'id_lodging' => 0,
                'name' => pSQL('Arrivée anticipée / Départ tardif'),
                'description' => pSQL('Arrivée dès 13h ou départ jusqu’à 13h selon disponibilité'),
                'price' => 25.00,
                'pricing_type' => 'per_stay',
                'active' => 1,
                'position' => 3,
            ));
        }

        return true;
    }

    /**
     * Create a hidden virtual PrestaShop product linked to a lodging (no shipping, native checkout & invoicing).
     *
     * @param string $lodgingName
     * @param float  $basePrice
     * @return int
     */
    public function createVirtualProductForLodging($lodgingName, $basePrice)
    {
        $languages = Language::getLanguages(false);
        $slug = Tools::str2url('sejour-' . $lodgingName);
        if (empty($slug)) {
            $slug = 'sejour-gite-' . time();
        }

        $product = new Product();
        $product->reference = 'HDGITE-' . strtoupper(substr(md5($lodgingName . microtime(true)), 0, 6));
        $product->is_virtual = 1;
        $product->active = 1;
        $product->visibility = 'none';
        $product->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY') ?: 2;
        $product->id_tax_rules_group = 0;
        $product->price = round((float) $basePrice, 2);
        $product->minimal_quantity = 1;
        $product->available_for_order = 1;
        $product->show_price = 1;

        foreach ($languages as $lang) {
            $idLang = (int) $lang['id_lang'];
            $product->name[$idLang] = 'Séjour — ' . $lodgingName;
            $product->link_rewrite[$idLang] = $slug;
            $product->description_short[$idLang] = '<p>Réservation de séjour (' . htmlspecialchars($lodgingName, ENT_QUOTES, 'UTF-8') . ').</p>';
            $product->description[$idLang] = '<p>Séjour incluant nuitées, frais de ménage, taxe de séjour et options sélectionnées.</p>';
        }

        if (!$product->add()) {
            return 0;
        }

        $product->addToCategories(array($product->id_category_default));
        StockAvailable::setQuantity((int) $product->id, 0, 9999);
        StockAvailable::setProductOutOfStock((int) $product->id, 1);

        return (int) $product->id;
    }

    /**
     * Ensure a lodging still has a valid virtual product in PrestaShop.
     *
     * @param array $lodging
     * @return int
     */
    public function ensureVirtualProduct(array $lodging)
    {
        $pid = (int) $lodging['id_product'];
        if ($pid > 0) {
            $p = new Product($pid);
            if (Validate::isLoadedObject($p)) {
                return $pid;
            }
        }

        $newPid = $this->createVirtualProductForLodging((string) $lodging['name'], (float) $lodging['base_price']);
        if ($newPid > 0) {
            Db::getInstance()->update(
                'hdgite_lodging',
                array('id_product' => (int) $newPid),
                '`id_lodging` = ' . (int) $lodging['id_lodging']
            );
        }

        return $newPid;
    }

    private function installAdminTab()
    {
        $existingId = (int) Tab::getIdFromClassName('AdminHdGiteManager');
        if ($existingId > 0) {
            return true;
        }

        $parentId = (int) Tab::getIdFromClassName('SELL');
        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminHdGiteManager';
        $tab->module = $this->name;
        $tab->id_parent = $parentId > 0 ? $parentId : 0;
        if (property_exists($tab, 'icon')) {
            $tab->icon = 'hotel';
        }

        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Gestion des Gîtes';
        }

        return (bool) $tab->add();
    }

    private function uninstallAdminTab()
    {
        $id = (int) Tab::getIdFromClassName('AdminHdGiteManager');
        if ($id > 0) {
            $tab = new Tab($id);
            $tab->delete();
        }
    }

    /**
     * Ensure 1.1.0 & 1.2.0 schema columns & defaults exist even after direct file deployment.
     */
    public function ensureSchemaUpToDate()
    {
        $db = Db::getInstance();
        $resTable = _DB_PREFIX_ . 'hdgite_reservation';
        $lodgTable = _DB_PREFIX_ . 'hdgite_lodging';

        $resCols = array(
            'reminder_count' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `hold_expires_at`',
            'last_reminder_at' => 'DATETIME NULL DEFAULT NULL AFTER `reminder_count`',
            'deposit_amount' => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `total_price`',
            'deposit_mode' => 'VARCHAR(32) NOT NULL DEFAULT "none" AFTER `deposit_amount`',
            'deposit_status' => 'VARCHAR(24) NOT NULL DEFAULT "none" AFTER `deposit_mode`',
            'deposit_reference' => 'VARCHAR(120) NOT NULL DEFAULT "" AFTER `deposit_status`',
            'deposit_retained_amount' => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `deposit_reference`',
            'deposit_notes' => 'TEXT NULL AFTER `deposit_retained_amount`',
            'deposit_requested_at' => 'DATETIME NULL DEFAULT NULL AFTER `deposit_notes`',
            'deposit_updated_at' => 'DATETIME NULL DEFAULT NULL AFTER `deposit_requested_at`',
        );
        foreach ($resCols as $col => $def) {
            $has = $db->executeS('SHOW COLUMNS FROM `' . $resTable . '` LIKE "' . pSQL($col) . '"', true, false);
            if (!is_array($has) || empty($has)) {
                $db->execute('ALTER TABLE `' . $resTable . '` ADD `' . $col . '` ' . $def);
            }
        }

        $lodgCols = array(
            'deposit_amount' => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `tourist_tax`',
            'deposit_mode' => 'VARCHAR(32) NOT NULL DEFAULT "none" AFTER `deposit_amount`',
            'deposit_external_url' => 'VARCHAR(255) NOT NULL DEFAULT "" AFTER `deposit_mode`',
            'deposit_instructions' => 'TEXT NULL AFTER `deposit_external_url`',
        );
        foreach ($lodgCols as $col => $def) {
            $has = $db->executeS('SHOW COLUMNS FROM `' . $lodgTable . '` LIKE "' . pSQL($col) . '"', true, false);
            if (!is_array($has) || empty($has)) {
                $db->execute('ALTER TABLE `' . $lodgTable . '` ADD `' . $col . '` ' . $def);
            }
        }

        if (Configuration::get('HDGITE_PENDING_TIMEOUT_HOURS') === false) {
            Configuration::updateValue('HDGITE_PENDING_TIMEOUT_HOURS', '72');
        }
        if (Configuration::get('HDGITE_PENDING_AUTO_CANCEL_ORDER') === false) {
            Configuration::updateValue('HDGITE_PENDING_AUTO_CANCEL_ORDER', '1');
        }
        if (Configuration::get('HDGITE_DEPOSIT_AUTO_REQUEST_DAYS') === false) {
            Configuration::updateValue('HDGITE_DEPOSIT_AUTO_REQUEST_DAYS', '0');
        }
        if (Configuration::get(self::CONFIG_API_ENABLED) === false) {
            Configuration::updateValue(self::CONFIG_API_ENABLED, '1');
        }
    }

    /* =========================================================================
     * MOBILE API AUTHENTICATION (SHA-256 HASHED TOKENS + OWNER/CONCIERGE ROLES)
     * ========================================================================= */

    public static function apiEnabled()
    {
        $v = Configuration::get(self::CONFIG_API_ENABLED);
        return $v === false ? true : ((int) $v === 1);
    }

    public static function generateApiToken($role = self::ROLE_OWNER)
    {
        $isConcierge = ($role === self::ROLE_CONCIERGE);
        $prefix = $isConcierge ? 'hdgc-' : 'hdg-';
        $raw = function_exists('random_bytes') ? bin2hex(random_bytes(20)) : sha1(uniqid('hdgite', true) . mt_rand());
        $token = $prefix . $raw;
        $hashKey = $isConcierge ? self::CONFIG_API_CONCIERGE_HASH : self::CONFIG_API_TOKEN_HASH;
        $hintKey = $isConcierge ? self::CONFIG_API_CONCIERGE_HINT : self::CONFIG_API_TOKEN_HINT;

        Configuration::updateValue($hashKey, hash('sha256', $token));
        Configuration::updateValue($hintKey, substr($token, 0, 9) . '…' . substr($token, -4));

        return $token;
    }

    public static function revokeApiToken($role = self::ROLE_OWNER)
    {
        $isConcierge = ($role === self::ROLE_CONCIERGE);
        Configuration::deleteByName($isConcierge ? self::CONFIG_API_CONCIERGE_HASH : self::CONFIG_API_TOKEN_HASH);
        Configuration::deleteByName($isConcierge ? self::CONFIG_API_CONCIERGE_HINT : self::CONFIG_API_TOKEN_HINT);
    }

    public static function hasApiToken($role = self::ROLE_OWNER)
    {
        $key = ($role === self::ROLE_CONCIERGE) ? self::CONFIG_API_CONCIERGE_HASH : self::CONFIG_API_TOKEN_HASH;
        return (string) Configuration::get($key) !== '';
    }

    public static function apiTokenHint($role = self::ROLE_OWNER)
    {
        $key = ($role === self::ROLE_CONCIERGE) ? self::CONFIG_API_CONCIERGE_HINT : self::CONFIG_API_TOKEN_HINT;
        return (string) Configuration::get($key);
    }

    /**
     * Validate API token against stored SHA-256 hashes and return its role ('owner'|'concierge') or null.
     *
     * @param string $candidate
     * @return string|null
     */
    public static function resolveTokenRole($candidate)
    {
        if (!is_string($candidate) || trim($candidate) === '') {
            return null;
        }
        $digest = hash('sha256', trim($candidate));

        $ownerHash = (string) Configuration::get(self::CONFIG_API_TOKEN_HASH);
        if ($ownerHash !== '' && hash_equals($ownerHash, $digest)) {
            return self::ROLE_OWNER;
        }

        $conciergeHash = (string) Configuration::get(self::CONFIG_API_CONCIERGE_HASH);
        if ($conciergeHash !== '' && hash_equals($conciergeHash, $digest)) {
            return self::ROLE_CONCIERGE;
        }

        return null;
    }

    /* =========================================================================
     * FRONT-OFFICE HOOKS & RENDERING
     * ========================================================================= */

    public function hookDisplayHeader()
    {
        $global = HdGiteService::getGlobalConfig();
        $phpSelf = isset($this->context->controller->php_self) ? (string) $this->context->controller->php_self : '';
        $moduleName = (string) Tools::getValue('module');

        $needsAssets = ($moduleName === $this->name)
            || ($phpSelf === 'index' && !empty($global['display_on_home']))
            || in_array($phpSelf, array('cart', 'order'), true);

        if ($needsAssets) {
            $this->context->controller->registerStylesheet(
                'module-hdgitemanager-front',
                'modules/' . $this->name . '/views/css/front.css',
                array('media' => 'all', 'priority' => 150)
            );
            $this->context->controller->registerJavascript(
                'module-hdgitemanager-front',
                'modules/' . $this->name . '/views/js/front.js',
                array('position' => 'bottom', 'priority' => 150)
            );
        }
    }

    public function hookDisplayHome()
    {
        $global = HdGiteService::getGlobalConfig();
        if (!(int) $global['display_on_home']) {
            return '';
        }

        return $this->renderFrontBookingShowcase();
    }

    /**
     * Shared renderer for displayHome and dedicated /module/hdgitemanager/booking page.
     *
     * @param int $requestedLodgingId
     * @return string
     */
    public function renderFrontBookingShowcase($requestedLodgingId = 0)
    {
        $lodgings = HdGiteService::getLodgings(true);
        if (empty($lodgings)) {
            return '';
        }

        $selectedId = (int) $requestedLodgingId;
        if ($selectedId <= 0) {
            $selectedId = (int) Tools::getValue('lodging');
        }

        $current = $lodgings[0];
        foreach ($lodgings as $l) {
            if ((int) $l['id_lodging'] === $selectedId) {
                $current = $l;
                break;
            }
        }

        $currentId = (int) $current['id_lodging'];
        $global = HdGiteService::getGlobalConfig();
        $extras = HdGiteService::getExtras($currentId, true);
        $seasons = HdGiteService::getSeasons($currentId, true);

        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $limit = (new DateTimeImmutable('+18 months'))->format('Y-m-d');
        $cartId = isset($this->context->cart) ? (int) $this->context->cart->id : 0;
        $unavailable = HdGiteService::getUnavailableNights($currentId, $today, $limit, $cartId);

        $amenitiesRaw = preg_split('/\r\n|\r|\n/', (string) $current['amenities']);
        $amenities = array_values(array_filter(array_map('trim', is_array($amenitiesRaw) ? $amenitiesRaw : array())));

        $descRaw = preg_split('/\r\n\r\n|\n\n/', (string) $current['description']);
        $paragraphs = array_values(array_filter(array_map('trim', is_array($descRaw) ? $descRaw : array())));

        $extrasFormatted = array();
        foreach ($extras as $ex) {
            $ex['pricing_label'] = HdGiteService::getPricingTypeLabel((string) $ex['pricing_type']);
            $extrasFormatted[] = $ex;
        }

        $minPrice = (float) $current['base_price'];
        foreach ($seasons as $s) {
            if ((float) $s['price_per_night'] < $minPrice) {
                $minPrice = (float) $s['price_per_night'];
            }
        }

        $ajaxUrl = $this->context->link->getModuleLink($this->name, 'ajax', array(), true);
        $bookingPageUrl = $this->context->link->getModuleLink($this->name, 'booking', array(), true);

        $depMode = isset($current['deposit_mode']) ? (string) $current['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
        $depAmount = ($depMode !== HdGiteService::DEPOSIT_MODE_NONE && isset($current['deposit_amount']))
            ? round(max(0.0, (float) $current['deposit_amount']), 2)
            : 0.0;

        $this->context->smarty->assign(array(
            'hdg_global' => $global,
            'hdg_lodgings' => $lodgings,
            'hdg_current' => $current,
            'hdg_deposit_amount' => $depAmount,
            'hdg_deposit_mode' => $depMode,
            'hdg_deposit_mode_label' => HdGiteService::getDepositModeLabel($depMode, true),
            'hdg_deposit_instructions' => isset($current['deposit_instructions']) ? (string) $current['deposit_instructions'] : '',
            'hdg_amenities' => $amenities,
            'hdg_paragraphs' => $paragraphs,
            'hdg_extras' => $extrasFormatted,
            'hdg_seasons' => $seasons,
            'hdg_min_price' => $minPrice,
            'hdg_unavailable_json' => json_encode($unavailable),
            'hdg_ajax_url' => $ajaxUrl,
            'hdg_booking_url' => $bookingPageUrl,
            'hdg_contact_url' => $this->context->link->getPageLink('contact', true),
        ));

        return $this->display(__FILE__, 'views/templates/hook/showcase.tpl');
    }

    /**
     * PrestaShop >= 8.1 dynamic stay price calculation (zero core overrides).
     *
     * @param array $params
     */
    public function hookActionProductPriceCalculation($params)
    {
        $productId = (int) (isset($params['id_product']) ? $params['id_product'] : 0);
        if ($productId <= 0) {
            return;
        }

        $lodging = HdGiteService::getLodgingByProductId($productId);
        if (!$lodging) {
            return;
        }

        $cartId = (int) (isset($params['id_cart']) ? $params['id_cart'] : 0);
        if ($cartId <= 0 && isset($params['context']->cart) && $params['context']->cart instanceof Cart) {
            $cartId = (int) $params['context']->cart->id;
        }
        if ($cartId <= 0 && isset($this->context->cart) && $this->context->cart instanceof Cart) {
            $cartId = (int) $this->context->cart->id;
        }

        if ($cartId > 0) {
            $res = HdGiteService::getReservationByCartId($cartId);
            if ($res !== null && (int) $res['id_lodging'] === (int) $lodging['id_lodging'] && (float) $res['total_price'] > 0) {
                $params['price'] = (float) $res['total_price'];
                return;
            }
        }

        $params['price'] = (float) $lodging['base_price'];
    }

    public function hookDisplayShoppingCartFooter()
    {
        return $this->renderCheckoutRecap();
    }

    public function hookDisplayCheckoutSummaryTop()
    {
        return $this->renderCheckoutRecap();
    }

    private function renderCheckoutRecap()
    {
        if (!isset($this->context->cart) || !$this->context->cart instanceof Cart || (int) $this->context->cart->id <= 0) {
            return '';
        }

        $res = HdGiteService::getReservationByCartId((int) $this->context->cart->id);
        if ($res === null) {
            return '';
        }

        $depMode = isset($res['deposit_mode']) ? (string) $res['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
        $this->context->smarty->assign(array(
            'hdg_res' => $res,
            'hdg_checkin_fr' => HdGiteService::formatDateFr((string) $res['check_in']),
            'hdg_checkout_fr' => HdGiteService::formatDateFr((string) $res['check_out']),
            'hdg_deposit_mode_label' => HdGiteService::getDepositModeLabel($depMode, true),
            'hdg_global' => HdGiteService::getGlobalConfig(),
        ));

        return $this->display(__FILE__, 'views/templates/hook/checkout_recap.tpl');
    }

    public function hookActionValidateOrder($params)
    {
        if (empty($params['cart']) || empty($params['order']) || empty($params['customer'])) {
            return;
        }

        $cart = $params['cart'];
        $order = $params['order'];
        $customer = $params['customer'];

        $res = HdGiteService::getReservationByCartId((int) $cart->id);
        if ($res === null) {
            return;
        }

        $phone = '';
        if ((int) $order->id_address_invoice > 0) {
            $address = new Address((int) $order->id_address_invoice);
            if (Validate::isLoadedObject($address)) {
                $phone = (string) ($address->phone_mobile ?: $address->phone);
            }
        }

        $orderState = isset($params['orderStatus']) && $params['orderStatus'] instanceof OrderState
            ? $params['orderStatus']
            : new OrderState((int) $order->current_state);
        $isPaid = (
            (Validate::isLoadedObject($orderState) && !empty($orderState->paid))
            || (int) $order->current_state === (int) Configuration::get('PS_OS_PAYMENT')
            || $order->hasBeenPaid()
        );

        HdGiteService::confirmOrderReservation(
            (int) $cart->id,
            (int) $order->id,
            (int) $customer->id,
            trim($customer->firstname . ' ' . $customer->lastname),
            (string) $customer->email,
            $phone,
            $isPaid
        );
    }

    public function hookActionPaymentConfirmation($params)
    {
        $orderId = (int) (isset($params['id_order']) ? $params['id_order'] : 0);
        if ($orderId > 0) {
            HdGiteService::markOrderReservationPaid($orderId);
        }
    }

    public function hookActionOrderStatusPostUpdate($params)
    {
        if (empty($params['id_order']) || empty($params['newOrderStatus'])) {
            return;
        }

        $orderId = (int) $params['id_order'];
        $newState = $params['newOrderStatus'];
        $newStatusId = (int) $newState->id;

        // Paid state -> promote pending/hold reservation to confirmed!
        if (!empty($newState->paid) || $newStatusId === (int) Configuration::get('PS_OS_PAYMENT')) {
            HdGiteService::markOrderReservationPaid($orderId);
            return;
        }

        $cancelledIds = array_filter(array(
            (int) Configuration::get('PS_OS_CANCELED'),
            (int) Configuration::get('PS_OS_REFUND'),
            (int) Configuration::get('PS_OS_ERROR'),
        ));

        if (in_array($newStatusId, $cancelledIds, true)) {
            HdGiteService::cancelOrderReservation($orderId);
        }
    }

    public function hookDisplayAdminOrderMain($params)
    {
        return $this->renderAdminOrderCard($params);
    }

    public function hookDisplayAdminOrder($params)
    {
        return $this->renderAdminOrderCard($params);
    }

    private function renderAdminOrderCard($params)
    {
        if (self::$adminOrderRendered) {
            return '';
        }
        $orderId = (int) (isset($params['id_order']) ? $params['id_order'] : 0);
        if ($orderId <= 0) {
            return '';
        }

        HdGiteService::purgeExpiredHolds();
        $res = HdGiteService::getReservationByOrderId($orderId);
        if ($res === null) {
            return '';
        }

        self::$adminOrderRendered = true;
        $depMode = isset($res['deposit_mode']) ? (string) $res['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
        $depStatus = isset($res['deposit_status']) ? (string) $res['deposit_status'] : HdGiteService::DEPOSIT_STATUS_NONE;
        $this->context->smarty->assign(array(
            'hdg_res' => $res,
            'hdg_checkin_fr' => HdGiteService::formatDateFr((string) $res['check_in']),
            'hdg_checkout_fr' => HdGiteService::formatDateFr((string) $res['check_out']),
            'hdg_status_label' => HdGiteService::getStatusLabel((string) $res['status']),
            'hdg_expires_fr' => !empty($res['hold_expires_at']) ? HdGiteService::formatDateTimeFr((string) $res['hold_expires_at']) : '',
            'hdg_last_reminder_fr' => !empty($res['last_reminder_at']) ? HdGiteService::formatDateTimeFr((string) $res['last_reminder_at']) : '',
            'hdg_deposit_mode_label' => HdGiteService::getDepositModeLabel($depMode, true),
            'hdg_deposit_status_label' => HdGiteService::getDepositStatusLabel($depStatus),
        ));

        return $this->display(__FILE__, 'views/templates/hook/admin_order.tpl');
    }

    public function hookActionAdminControllerSetMedia()
    {
        $controller = (string) Tools::getValue('controller');
        $configure = (string) Tools::getValue('configure');
        if ($controller === 'AdminHdGiteManager' || $configure === $this->name) {
            $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
        }
    }

    /* =========================================================================
     * BACK-OFFICE 6-TAB MANAGEMENT DASHBOARD
     * ========================================================================= */

    public function getContent()
    {
        $baseUrl = $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        return $this->renderAdminPanel($baseUrl);
    }

    /**
     * @param string $baseUrl
     * @return string
     */
    public function renderAdminPanel($baseUrl)
    {
        $this->ensureSchemaUpToDate();

        $messages = array();
        $errors = array();
        $activeTab = (string) (Tools::getValue('hdg_tab') ?: 'calendar');

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && Tools::getValue('hdg_action')) {
            $this->handleAdminPost((string) Tools::getValue('hdg_action'), $messages, $errors, $activeTab);
        }

        $lodgings = HdGiteService::getLodgings(false);
        $filterLodgingId = (int) Tools::getValue('hdg_lodging');
        if ($filterLodgingId <= 0 && !empty($lodgings)) {
            $filterLodgingId = (int) $lodgings[0]['id_lodging'];
        }

        $editLodgingId = (int) Tools::getValue('edit_lodging');
        $editingLodging = null;
        if ($editLodgingId > 0) {
            $editingLodging = HdGiteService::getLodging($editLodgingId);
        }

        $monthParam = (string) Tools::getValue('hdg_month');
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = date('Y-m');
        }
        $monthStart = DateTimeImmutable::createFromFormat('!Y-m-d', $monthParam . '-01');
        if (!$monthStart) {
            $monthStart = new DateTimeImmutable('first day of this month');
        }

        $calData = $this->buildAdminMonthCalendar($monthStart, $filterLodgingId);
        $global = HdGiteService::getGlobalConfig();
        $seasons = HdGiteService::getSeasons(null, false);
        $extras = HdGiteService::getExtras(null, false);
        $reservations = HdGiteService::getReservations(null, null, null, true);

        $lodgingMap = array(0 => 'Tous les gîtes');
        foreach ($lodgings as $l) {
            $lodgingMap[(int) $l['id_lodging']] = (string) $l['name'];
        }

        foreach ($lodgings as &$l) {
            $dm = isset($l['deposit_mode']) ? (string) $l['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
            $l['deposit_amount'] = isset($l['deposit_amount']) ? (float) $l['deposit_amount'] : 0.0;
            $l['deposit_mode'] = $dm;
            $l['deposit_mode_label'] = HdGiteService::getDepositModeLabel($dm, true);
        }
        unset($l);

        foreach ($reservations as &$r) {
            $r['check_in_fr'] = HdGiteService::formatDateFr((string) $r['check_in']);
            $r['check_out_fr'] = HdGiteService::formatDateFr((string) $r['check_out']);
            $r['status_label'] = HdGiteService::getStatusLabel((string) $r['status']);
            $r['hold_expires_fr'] = !empty($r['hold_expires_at']) ? HdGiteService::formatDateTimeFr((string) $r['hold_expires_at']) : '';
            $r['last_reminder_fr'] = !empty($r['last_reminder_at']) ? HdGiteService::formatDateTimeFr((string) $r['last_reminder_at']) : '';
            $r['reminder_count'] = isset($r['reminder_count']) ? (int) $r['reminder_count'] : 0;
            $r['deposit_amount'] = isset($r['deposit_amount']) ? (float) $r['deposit_amount'] : 0.0;
            $r['deposit_mode'] = isset($r['deposit_mode']) ? (string) $r['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
            $r['deposit_status'] = isset($r['deposit_status']) ? (string) $r['deposit_status'] : HdGiteService::DEPOSIT_STATUS_NONE;
            $r['deposit_mode_label'] = HdGiteService::getDepositModeLabel($r['deposit_mode'], true);
            $r['deposit_status_label'] = HdGiteService::getDepositStatusLabel($r['deposit_status']);
            $r['deposit_retained_amount'] = isset($r['deposit_retained_amount']) ? (float) $r['deposit_retained_amount'] : 0.0;
            $r['deposit_requested_fr'] = !empty($r['deposit_requested_at']) ? HdGiteService::formatDateTimeFr((string) $r['deposit_requested_at']) : '';
            $r['deposit_updated_fr'] = !empty($r['deposit_updated_at']) ? HdGiteService::formatDateTimeFr((string) $r['deposit_updated_at']) : '';
        }
        unset($r);

        foreach ($seasons as &$s) {
            $s['date_start_fr'] = HdGiteService::formatDateFr((string) $s['date_start']);
            $s['date_end_fr'] = HdGiteService::formatDateFr((string) $s['date_end']);
            $lid = (int) $s['id_lodging'];
            $s['lodging_label'] = isset($lodgingMap[$lid]) ? $lodgingMap[$lid] : ('Gîte #' . $lid);
        }
        unset($s);

        foreach ($extras as &$ex) {
            $lid = (int) $ex['id_lodging'];
            $ex['lodging_label'] = isset($lodgingMap[$lid]) ? $lodgingMap[$lid] : ('Gîte #' . $lid);
            $ex['pricing_label'] = HdGiteService::getPricingTypeLabel((string) $ex['pricing_type']);
        }
        unset($ex);

        $icalGlobalUrl = $this->context->link->getModuleLink($this->name, 'ical', array('token' => $global['ical_token']), true);
        $icalLodgingUrl = $this->context->link->getModuleLink($this->name, 'ical', array('token' => $global['ical_token'], 'lodging' => $filterLodgingId), true);
        $cronUrl = $this->context->link->getModuleLink($this->name, 'cron', array('token' => $global['ical_token']), true);
        $dedicatedBookingUrl = $this->context->link->getModuleLink($this->name, 'booking', array(), true);
        $shopBaseUrl = rtrim((string) $this->context->shop->getBaseURL(true), '/');
        $apiEndpointUrl = $shopBaseUrl . '/index.php?fc=module&module=' . $this->name . '&controller=api';

        $this->context->smarty->assign(array(
            'hdg_base_url' => $baseUrl,
            'hdg_active_tab' => $activeTab,
            'hdg_messages' => $messages,
            'hdg_errors' => $errors,
            'hdg_global' => $global,
            'hdg_lodgings' => $lodgings,
            'hdg_filter_lodging' => $filterLodgingId,
            'hdg_editing_lodging' => $editingLodging,
            'hdg_seasons' => $seasons,
            'hdg_extras' => $extras,
            'hdg_reservations' => $reservations,
            'hdg_cal' => $calData,
            'hdg_month_param' => $monthStart->format('Y-m'),
            'hdg_prev_month' => $monthStart->modify('-1 month')->format('Y-m'),
            'hdg_next_month' => $monthStart->modify('+1 month')->format('Y-m'),
            'hdg_ical_global_url' => $icalGlobalUrl,
            'hdg_ical_lodging_url' => $icalLodgingUrl,
            'hdg_cron_url' => $cronUrl,
            'hdg_booking_url' => $dedicatedBookingUrl,
            'hdg_front_url' => $this->context->link->getPageLink('index', true),
            'hdg_logo_url' => $this->_path . 'logo.png',
            'hdg_ps_version' => _PS_VERSION_,
            'hdg_pricing_mode' => HdGiteService::usesLegacySpecificPrice() ? 'SpecificPrice panier (PS 1.7 / 8.0)' : 'Hook natif actionProductPriceCalculation (PS 8.1+ / 9.x)',
            'hdg_api_enabled' => self::apiEnabled(),
            'hdg_has_owner_token' => self::hasApiToken(self::ROLE_OWNER),
            'hdg_owner_token_hint' => self::apiTokenHint(self::ROLE_OWNER),
            'hdg_has_concierge_token' => self::hasApiToken(self::ROLE_CONCIERGE),
            'hdg_concierge_token_hint' => self::apiTokenHint(self::ROLE_CONCIERGE),
            'hdg_shop_base_url' => $shopBaseUrl,
            'hdg_api_endpoint_url' => $apiEndpointUrl,
            'hdg_pairing' => $this->generatedMobilePairing,
        ));

        return $this->display(__FILE__, 'views/templates/admin/panel.tpl');
    }

    private function handleAdminPost($action, array &$messages, array &$errors, &$activeTab)
    {
        $db = Db::getInstance();

        if ($action === 'save_global') {
            $activeTab = 'settings';
            Configuration::updateValue('HDGITE_DISPLAY_ON_HOME', (int) Tools::getValue('display_on_home') ? '1' : '0');
            Configuration::updateValue('HDGITE_ACCENT_COLOR', preg_match('/^#[0-9a-fA-F]{6}$/', (string) Tools::getValue('accent_color')) ? (string) Tools::getValue('accent_color') : '#3B5949');
            Configuration::updateValue('HDGITE_SECONDARY_COLOR', preg_match('/^#[0-9a-fA-F]{6}$/', (string) Tools::getValue('secondary_color')) ? (string) Tools::getValue('secondary_color') : '#B86B4B');
            Configuration::updateValue('HDGITE_HOLD_MINUTES', (string) max(5, (int) Tools::getValue('hold_minutes')));
            Configuration::updateValue('HDGITE_PENDING_TIMEOUT_HOURS', (string) max(0, min(720, (int) Tools::getValue('pending_timeout_hours'))));
            Configuration::updateValue('HDGITE_PENDING_AUTO_CANCEL_ORDER', (int) Tools::getValue('pending_auto_cancel_order') ? '1' : '0');
            Configuration::updateValue('HDGITE_DEPOSIT_AUTO_REQUEST_DAYS', (string) max(0, min(60, (int) Tools::getValue('deposit_auto_request_days'))));
            Configuration::updateValue('HDGITE_CONTACT_EMAIL', trim((string) Tools::getValue('contact_email')));
            Configuration::updateValue('HDGITE_CONTACT_PHONE', trim((string) Tools::getValue('contact_phone')));
            $messages[] = 'Réglages généraux enregistrés.';
            return;
        }

        if ($action === 'save_lodging') {
            $activeTab = 'lodgings';
            $id = (int) Tools::getValue('id_lodging');
            $name = trim((string) Tools::getValue('lodging_name'));
            if ($name === '') {
                $errors[] = 'Le nom du gîte est obligatoire.';
                return;
            }

            $basePrice = max(1.0, (float) str_replace(',', '.', (string) Tools::getValue('base_price')));
            $depMode = (string) Tools::getValue('deposit_mode');
            if (!in_array($depMode, array(
                HdGiteService::DEPOSIT_MODE_NONE,
                HdGiteService::DEPOSIT_MODE_ONSITE,
                HdGiteService::DEPOSIT_MODE_TRANSFER,
                HdGiteService::DEPOSIT_MODE_EXTERNAL,
            ), true)) {
                $depMode = HdGiteService::DEPOSIT_MODE_NONE;
            }
            $depAmount = round(max(0.0, (float) str_replace(',', '.', (string) Tools::getValue('deposit_amount'))), 2);
            if ($depAmount <= 0 || $depMode === HdGiteService::DEPOSIT_MODE_NONE) {
                $depAmount = 0.0;
                $depMode = HdGiteService::DEPOSIT_MODE_NONE;
            }

            $data = array(
                'name' => pSQL($name),
                'subtitle' => pSQL(trim((string) Tools::getValue('subtitle'))),
                'location' => pSQL(trim((string) Tools::getValue('location'))),
                'description' => pSQL(trim((string) Tools::getValue('description'))),
                'amenities' => pSQL(trim((string) Tools::getValue('amenities'))),
                'hero_image_url' => pSQL(trim((string) Tools::getValue('hero_image_url'))),
                'base_price' => round($basePrice, 2),
                'weekend_price' => round(max(0.0, (float) str_replace(',', '.', (string) Tools::getValue('weekend_price'))), 2),
                'min_nights' => max(1, (int) Tools::getValue('min_nights')),
                'max_nights' => max(1, (int) Tools::getValue('max_nights')),
                'max_adults' => max(1, (int) Tools::getValue('max_adults')),
                'max_children' => max(0, (int) Tools::getValue('max_children')),
                'max_guests' => max(1, (int) Tools::getValue('max_guests')),
                'cleaning_fee' => round(max(0.0, (float) str_replace(',', '.', (string) Tools::getValue('cleaning_fee'))), 2),
                'tourist_tax' => round(max(0.0, (float) str_replace(',', '.', (string) Tools::getValue('tourist_tax'))), 2),
                'deposit_amount' => $depAmount,
                'deposit_mode' => pSQL($depMode),
                'deposit_external_url' => pSQL(trim((string) Tools::getValue('deposit_external_url'))),
                'deposit_instructions' => pSQL(trim((string) Tools::getValue('deposit_instructions'))),
                'checkin_time' => pSQL(trim((string) Tools::getValue('checkin_time')) ?: '16h00'),
                'checkout_time' => pSQL(trim((string) Tools::getValue('checkout_time')) ?: '10h00'),
                'active' => (int) Tools::getValue('active') ? 1 : 0,
            );

            if ($id > 0) {
                $existing = HdGiteService::getLodging($id);
                $db->update('hdgite_lodging', $data, '`id_lodging` = ' . $id);
                if ($existing && (int) $existing['id_product'] > 0) {
                    $p = new Product((int) $existing['id_product']);
                    if (Validate::isLoadedObject($p)) {
                        $p->price = round($basePrice, 2);
                        foreach (Language::getLanguages(false) as $lang) {
                            $p->name[(int) $lang['id_lang']] = 'Séjour — ' . $name;
                        }
                        $p->update();
                    }
                }
                $messages[] = 'Gîte mis à jour avec succès.';
            } else {
                $pid = $this->createVirtualProductForLodging($name, $basePrice);
                $data['id_product'] = (int) $pid;
                $data['position'] = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hdgite_lodging`') + 1;
                $db->insert('hdgite_lodging', $data);
                $messages[] = 'Nouveau gîte créé (et produit virtuel PrestaShop associé automatiquement).';
            }
            return;
        }

        if ($action === 'delete_lodging') {
            $activeTab = 'lodgings';
            $id = (int) Tools::getValue('id_lodging');
            $count = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hdgite_lodging`');
            if ($count <= 1) {
                $errors[] = 'Vous devez conserver au moins un gîte configuré.';
                return;
            }
            $db->delete('hdgite_lodging', '`id_lodging` = ' . $id);
            $messages[] = 'Gîte supprimé.';
            return;
        }

        if ($action === 'add_season') {
            $activeTab = 'seasons';
            $name = trim((string) Tools::getValue('season_name'));
            $start = trim((string) Tools::getValue('season_start'));
            $end = trim((string) Tools::getValue('season_end'));
            $price = (float) str_replace(',', '.', (string) Tools::getValue('season_price'));
            $wkRaw = trim((string) Tools::getValue('season_weekend_price'));
            $wkPrice = ($wkRaw !== '' && (float) str_replace(',', '.', $wkRaw) > 0) ? (float) str_replace(',', '.', $wkRaw) : null;

            if ($name === '' || $start === '' || $end === '' || $end < $start || $price <= 0) {
                $errors[] = 'Veuillez vérifier le nom, les dates et le tarif de la saison.';
                return;
            }

            $db->insert('hdgite_season', array(
                'id_lodging' => max(0, (int) Tools::getValue('season_lodging')),
                'name' => pSQL($name),
                'date_start' => pSQL($start),
                'date_end' => pSQL($end),
                'price_per_night' => round($price, 2),
                'weekend_price' => $wkPrice !== null ? round($wkPrice, 2) : null,
                'min_nights' => max(1, (int) Tools::getValue('season_min_nights')),
                'priority' => (int) Tools::getValue('season_priority'),
                'active' => 1,
            ), true);
            $messages[] = 'Saison tarifaire ajoutée.';
            return;
        }

        if ($action === 'toggle_season') {
            $activeTab = 'seasons';
            $db->execute('UPDATE `' . _DB_PREFIX_ . 'hdgite_season` SET `active` = IF(`active`=1,0,1) WHERE `id_season` = ' . (int) Tools::getValue('id_season'));
            $messages[] = 'Statut de la saison mis à jour.';
            return;
        }

        if ($action === 'delete_season') {
            $activeTab = 'seasons';
            $db->delete('hdgite_season', '`id_season` = ' . (int) Tools::getValue('id_season'));
            $messages[] = 'Saison supprimée.';
            return;
        }

        if ($action === 'add_extra') {
            $activeTab = 'extras';
            $name = trim((string) Tools::getValue('extra_name'));
            $type = (string) Tools::getValue('extra_pricing_type');
            if (!in_array($type, array('per_stay', 'per_night', 'per_person', 'per_person_night'), true)) {
                $type = 'per_stay';
            }
            if ($name === '') {
                $errors[] = 'Le nom de l’option est obligatoire.';
                return;
            }
            $db->insert('hdgite_extra', array(
                'id_lodging' => max(0, (int) Tools::getValue('extra_lodging')),
                'name' => pSQL($name),
                'description' => pSQL(trim((string) Tools::getValue('extra_description'))),
                'price' => round(max(0.0, (float) str_replace(',', '.', (string) Tools::getValue('extra_price'))), 2),
                'pricing_type' => pSQL($type),
                'active' => 1,
                'position' => 10,
            ));
            $messages[] = 'Option ajoutée.';
            return;
        }

        if ($action === 'toggle_extra') {
            $activeTab = 'extras';
            $db->execute('UPDATE `' . _DB_PREFIX_ . 'hdgite_extra` SET `active` = IF(`active`=1,0,1) WHERE `id_extra` = ' . (int) Tools::getValue('id_extra'));
            $messages[] = 'Statut de l’option mis à jour.';
            return;
        }

        if ($action === 'delete_extra') {
            $activeTab = 'extras';
            $db->delete('hdgite_extra', '`id_extra` = ' . (int) Tools::getValue('id_extra'));
            $messages[] = 'Option supprimée.';
            return;
        }

        if ($action === 'add_manual_booking') {
            $activeTab = 'calendar';
            $lodgingId = (int) Tools::getValue('manual_lodging');
            $checkIn = trim((string) Tools::getValue('manual_check_in'));
            $checkOut = trim((string) Tools::getValue('manual_check_out'));
            $rawStatus = (string) Tools::getValue('manual_status');
            if ($rawStatus === HdGiteService::STATUS_CONFIRMED) {
                $status = HdGiteService::STATUS_CONFIRMED;
            } elseif ($rawStatus === HdGiteService::STATUS_PENDING) {
                $status = HdGiteService::STATUS_PENDING;
            } else {
                $status = HdGiteService::STATUS_BLOCKED;
            }

            $dtIn = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
            $dtOut = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut);
            if ($lodgingId <= 0 || !$dtIn || !$dtOut || $dtOut <= $dtIn) {
                $errors[] = 'Gîte ou dates invalides (le départ doit être postérieur à l’arrivée).';
                return;
            }
            if (HdGiteService::hasOverlap($lodgingId, $checkIn, $checkOut)) {
                $errors[] = 'Ces dates chevauchent déjà une réservation ou un blocage sur ce gîte.';
                return;
            }

            $adults = max(1, (int) Tools::getValue('manual_adults'));
            $children = max(0, (int) Tools::getValue('manual_children'));
            $nights = (int) $dtIn->diff($dtOut)->format('%a');
            $nightsTotal = 0.0;
            $cleaningFee = 0.0;
            $touristTax = 0.0;
            $totalPrice = 0.0;

            $depAmount = 0.0;
            $depMode = HdGiteService::DEPOSIT_MODE_NONE;
            $depStatus = HdGiteService::DEPOSIT_STATUS_NONE;

            if ($status === HdGiteService::STATUS_CONFIRMED || $status === HdGiteService::STATUS_PENDING) {
                $quote = HdGiteService::calculateQuote($lodgingId, $checkIn, $checkOut, $adults, $children, array());
                if (!empty($quote['ok'])) {
                    $nightsTotal = (float) $quote['nights_total'];
                    $cleaningFee = (float) $quote['cleaning_fee'];
                    $touristTax = (float) $quote['tourist_tax'];
                    $totalPrice = (float) $quote['total_price'];
                    $depAmount = isset($quote['deposit_amount']) ? (float) $quote['deposit_amount'] : 0.0;
                    $depMode = isset($quote['deposit_mode']) ? (string) $quote['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
                    if ($depAmount > 0 && $depMode !== HdGiteService::DEPOSIT_MODE_NONE) {
                        $depStatus = HdGiteService::DEPOSIT_STATUS_PENDING;
                    }
                }
            }

            $holdExpiresAt = null;
            if ($status === HdGiteService::STATUS_PENDING) {
                $gCfg = HdGiteService::getGlobalConfig();
                if ((int) $gCfg['pending_timeout_hours'] > 0) {
                    $holdExpiresAt = date('Y-m-d H:i:s', strtotime('+' . (int) $gCfg['pending_timeout_hours'] . ' hours'));
                }
            }

            $now = date('Y-m-d H:i:s');
            $guestName = trim((string) Tools::getValue('manual_guest_name'));
            $db->insert('hdgite_reservation', array(
                'id_lodging' => $lodgingId,
                'id_cart' => null,
                'id_order' => null,
                'id_customer' => null,
                'check_in' => pSQL($checkIn),
                'check_out' => pSQL($checkOut),
                'adults' => $adults,
                'children' => $children,
                'nights' => $nights,
                'nights_total' => $nightsTotal,
                'cleaning_fee' => $cleaningFee,
                'tourist_tax' => $touristTax,
                'extras_total' => 0.00,
                'extras_json' => '[]',
                'total_price' => $totalPrice,
                'deposit_amount' => $depAmount,
                'deposit_mode' => pSQL($depMode),
                'deposit_status' => pSQL($depStatus),
                'status' => pSQL($status),
                'hold_expires_at' => $holdExpiresAt !== null ? pSQL($holdExpiresAt) : null,
                'reminder_count' => 0,
                'last_reminder_at' => null,
                'guest_name' => pSQL($guestName ?: ($status === HdGiteService::STATUS_BLOCKED ? 'Dates bloquées' : 'Réservation manuelle')),
                'guest_email' => pSQL(trim((string) Tools::getValue('manual_guest_email'))),
                'guest_phone' => pSQL(trim((string) Tools::getValue('manual_guest_phone'))),
                'notes' => pSQL(trim((string) Tools::getValue('manual_notes'))),
                'date_add' => pSQL($now),
                'date_upd' => pSQL($now),
            ), true);

            if ($status === HdGiteService::STATUS_BLOCKED) {
                $messages[] = 'Dates bloquées sur le calendrier.';
            } elseif ($status === HdGiteService::STATUS_PENDING) {
                $messages[] = 'Réservation enregistrée en attente de confirmation.';
            } else {
                $messages[] = 'Réservation manuelle confirmée enregistrée.';
            }
            return;
        }

        if ($action === 'send_pending_reminder') {
            $activeTab = 'calendar';
            $id = (int) Tools::getValue('id_reservation');
            $res = HdGiteService::sendPendingReminder($id);
            if (!empty($res['ok'])) {
                $messages[] = 'E-mail de relance envoyé avec succès à ' . $res['email'] . ' (réservation #' . $id . ').';
            } else {
                $errors[] = isset($res['error']) ? $res['error'] : 'Impossible d’envoyer la relance.';
            }
            return;
        }

        if ($action === 'confirm_reservation') {
            $activeTab = 'calendar';
            $id = (int) Tools::getValue('id_reservation');
            HdGiteService::confirmReservationById($id);
            $messages[] = 'Réservation #' . $id . ' passée au statut Confirmée.';
            return;
        }

        if ($action === 'send_deposit_request') {
            $activeTab = 'calendar';
            $id = (int) Tools::getValue('id_reservation');
            $res = HdGiteService::sendDepositRequest($id);
            if (!empty($res['ok'])) {
                $messages[] = 'Demande de caution envoyée par e-mail à ' . $res['email'] . ' (réservation #' . $id . ').';
            } else {
                $errors[] = isset($res['error']) ? $res['error'] : 'Impossible d’envoyer la demande de caution.';
            }
            return;
        }

        if ($action === 'mark_deposit_received') {
            $activeTab = 'calendar';
            $id = (int) Tools::getValue('id_reservation');
            $ref = trim((string) Tools::getValue('deposit_reference'));
            HdGiteService::markDepositReceived($id, $ref);
            $messages[] = 'Caution enregistrée comme reçue / active sur la réservation #' . $id . ($ref !== '' ? (' (réf. ' . $ref . ')') : '') . '.';
            return;
        }

        if ($action === 'mark_deposit_returned') {
            $activeTab = 'calendar';
            $id = (int) Tools::getValue('id_reservation');
            $r = HdGiteService::markDepositReturned($id, true);
            if (!empty($r['ok'])) {
                $messages[] = 'Caution marquée comme restituée / libérée sur la réservation #' . $id . (!empty($r['mail_sent']) ? ' (e-mail de confirmation envoyé au voyageur).' : '.');
            } else {
                $errors[] = isset($r['error']) ? $r['error'] : 'Impossible de mettre à jour la caution.';
            }
            return;
        }

        if ($action === 'mark_deposit_retained') {
            $activeTab = 'calendar';
            $id = (int) Tools::getValue('id_reservation');
            $amt = (float) str_replace(',', '.', (string) Tools::getValue('deposit_retained_amount'));
            $reason = trim((string) Tools::getValue('deposit_notes'));
            if ($amt <= 0) {
                $errors[] = 'Le montant retenu doit être supérieur à 0 €.';
                return;
            }
            $r = HdGiteService::markDepositRetained($id, $amt, $reason);
            if (!empty($r['ok'])) {
                $messages[] = 'Retenue sur caution enregistrée (' . number_format((float) $r['retained_amount'], 2, ',', ' ') . ' €) sur la réservation #' . $id . '.';
            } else {
                $errors[] = isset($r['error']) ? $r['error'] : 'Impossible d’enregistrer la retenue.';
            }
            return;
        }

        if ($action === 'cancel_reservation') {
            $activeTab = 'calendar';
            $db->update(
                'hdgite_reservation',
                array('status' => HdGiteService::STATUS_CANCELLED, 'hold_expires_at' => null, 'date_upd' => date('Y-m-d H:i:s')),
                '`id_reservation` = ' . (int) Tools::getValue('id_reservation'),
                1,
                true
            );
            $messages[] = 'Réservation / blocage annulé (les dates sont libérées).';
            return;
        }

        if ($action === 'delete_reservation') {
            $activeTab = 'calendar';
            $db->delete('hdgite_reservation', '`id_reservation` = ' . (int) Tools::getValue('id_reservation'));
            $messages[] = 'Entrée supprimée.';
            return;
        }

        if ($action === 'save_mobile_api') {
            $activeTab = 'mobile';
            Configuration::updateValue(self::CONFIG_API_ENABLED, (int) Tools::getValue('api_enabled') ? '1' : '0');
            $messages[] = 'État de l’API mobile enregistré.';
            return;
        }

        if ($action === 'generate_api_token') {
            $activeTab = 'mobile';
            $role = ((string) Tools::getValue('token_role') === self::ROLE_CONCIERGE)
                ? self::ROLE_CONCIERGE
                : self::ROLE_OWNER;
            $plainToken = self::generateApiToken($role);
            $shopBaseUrl = rtrim((string) $this->context->shop->getBaseURL(true), '/');
            $shopName = (string) Configuration::get('PS_SHOP_NAME');
            $payload = 'hdgite://connect?url=' . rawurlencode($shopBaseUrl)
                . '&token=' . rawurlencode($plainToken)
                . '&role=' . rawurlencode($role)
                . '&shop=' . rawurlencode($shopName);
            $qrSvg = '';
            try {
                $qrSvg = HdGiteQrCodeSvg::renderSvg($payload, 230);
            } catch (Throwable $e) {
                $errors[] = 'Impossible de générer le QR code : ' . $e->getMessage();
            }
            $this->generatedMobilePairing = array(
                'role' => $role,
                'role_label' => ($role === self::ROLE_CONCIERGE) ? 'Conciergerie / Ménage (lecture seule sans tarifs)' : 'Propriétaire (accès complet)',
                'token' => $plainToken,
                'shop_url' => $shopBaseUrl,
                'payload' => $payload,
                'qr_svg' => $qrSvg,
            );
            $messages[] = ($role === self::ROLE_CONCIERGE)
                ? 'Nouveau token Conciergerie généré : scannez le QR code ci-dessous depuis l’application Android (affiché une seule fois).'
                : 'Nouveau token Propriétaire généré : scannez le QR code ci-dessous depuis l’application Android (affiché une seule fois).';
            return;
        }

        if ($action === 'revoke_api_token') {
            $activeTab = 'mobile';
            $role = ((string) Tools::getValue('token_role') === self::ROLE_CONCIERGE)
                ? self::ROLE_CONCIERGE
                : self::ROLE_OWNER;
            self::revokeApiToken($role);
            $messages[] = ($role === self::ROLE_CONCIERGE)
                ? 'Token Conciergerie révoqué.'
                : 'Token Propriétaire révoqué.';
            return;
        }
    }

    private function buildAdminMonthCalendar(DateTimeImmutable $monthStart, $lodgingId)
    {
        $monthsFr = array(
            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
        );

        $daysInMonth = (int) $monthStart->format('t');
        $monthEnd = $monthStart->modify('last day of this month');
        $reservations = HdGiteService::getReservations(
            (int) $lodgingId,
            $monthStart->format('Y-m-d'),
            $monthEnd->format('Y-m-d'),
            false
        );

        $dayStatus = array();
        foreach ($reservations as $res) {
            $cur = new DateTimeImmutable($res['check_in']);
            $end = new DateTimeImmutable($res['check_out']);
            while ($cur < $end) {
                $d = $cur->format('Y-m-d');
                if ($d >= $monthStart->format('Y-m-d') && $d <= $monthEnd->format('Y-m-d')) {
                    $label = $res['guest_name'] ?: ($res['status'] === HdGiteService::STATUS_BLOCKED ? 'Bloqué' : 'Réservé');
                    if ($res['status'] === HdGiteService::STATUS_PENDING) {
                        $label = 'Attente · ' . $label;
                    }
                    $dayStatus[$d] = array(
                        'status' => $res['status'],
                        'label' => $label,
                    );
                }
                $cur = $cur->modify('+1 day');
            }
        }

        $firstWeekday = (int) $monthStart->format('N');
        $cells = array();
        for ($i = 1; $i < $firstWeekday; $i++) {
            $cells[] = null;
        }
        $todayStr = date('Y-m-d');
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dateStr = $monthStart->format('Y-m-') . str_pad((string) $d, 2, '0', STR_PAD_LEFT);
            $info = isset($dayStatus[$dateStr]) ? $dayStatus[$dateStr] : null;
            $cells[] = array(
                'day' => $d,
                'date' => $dateStr,
                'is_today' => ($dateStr === $todayStr),
                'status' => $info ? $info['status'] : 'free',
                'label' => $info ? $info['label'] : '',
            );
        }
        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }

        return array(
            'title' => $monthsFr[(int) $monthStart->format('n')] . ' ' . $monthStart->format('Y'),
            'weeks' => array_chunk($cells, 7),
        );
    }
}
