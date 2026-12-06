<?php
/**
 * HD Gîte Manager — Core service for multi-lodging pricing, availability, locking & iCal.
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class HdGiteService
{
    const STATUS_HOLD = 'hold';
    const STATUS_PENDING = 'pending';
    const STATUS_CONFIRMED = 'confirmed';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_BLOCKED = 'blocked';

    const DEPOSIT_MODE_NONE = 'none';
    const DEPOSIT_MODE_ONSITE = 'onsite_check';
    const DEPOSIT_MODE_TRANSFER = 'bank_transfer';
    const DEPOSIT_MODE_EXTERNAL = 'external_link';

    const DEPOSIT_STATUS_NONE = 'none';
    const DEPOSIT_STATUS_PENDING = 'pending';
    const DEPOSIT_STATUS_RECEIVED = 'received';
    const DEPOSIT_STATUS_RETURNED = 'returned';
    const DEPOSIT_STATUS_RETAINED = 'retained';

    /**
     * Global module settings.
     *
     * @return array
     */
    public static function getGlobalConfig()
    {
        $pendingTimeoutRaw = Configuration::get('HDGITE_PENDING_TIMEOUT_HOURS');
        $pendingAutoCancelRaw = Configuration::get('HDGITE_PENDING_AUTO_CANCEL_ORDER');
        $depositAutoDaysRaw = Configuration::get('HDGITE_DEPOSIT_AUTO_REQUEST_DAYS');

        return array(
            'display_on_home' => (int) Configuration::get('HDGITE_DISPLAY_ON_HOME'),
            'accent_color' => (string) (Configuration::get('HDGITE_ACCENT_COLOR') ?: '#3B5949'),
            'secondary_color' => (string) (Configuration::get('HDGITE_SECONDARY_COLOR') ?: '#B86B4B'),
            'hold_minutes' => max(5, (int) (Configuration::get('HDGITE_HOLD_MINUTES') ?: 20)),
            'pending_timeout_hours' => $pendingTimeoutRaw !== false ? max(0, (int) $pendingTimeoutRaw) : 72,
            'pending_auto_cancel_order' => $pendingAutoCancelRaw !== false ? ((int) $pendingAutoCancelRaw === 1 ? 1 : 0) : 1,
            'deposit_auto_request_days' => $depositAutoDaysRaw !== false ? max(0, (int) $depositAutoDaysRaw) : 0,
            'contact_email' => (string) (Configuration::get('HDGITE_CONTACT_EMAIL') ?: Configuration::get('PS_SHOP_EMAIL')),
            'contact_phone' => (string) (Configuration::get('HDGITE_CONTACT_PHONE') ?: ''),
            'ical_token' => (string) Configuration::get('HDGITE_ICAL_TOKEN'),
        );
    }

    /**
     * Purge expired temporary checkout holds AND expired pending-payment reservations.
     *
     * @return array
     */
    public static function purgeExpiredHolds()
    {
        $db = Db::getInstance();
        $stats = array(
            'expired_holds' => 0,
            'expired_pending' => 0,
            'cancelled_orders' => 0,
        );

        // 1. Release expired checkout cart holds
        if (self::usesLegacySpecificPrice()) {
            $expired = $db->executeS(
                'SELECT r.`id_cart`, l.`id_product`
                 FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
                 INNER JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
                 WHERE r.`status` = "' . pSQL(self::STATUS_HOLD) . '"
                   AND r.`hold_expires_at` IS NOT NULL
                   AND r.`hold_expires_at` < NOW()',
                true,
                false
            );
            if (is_array($expired)) {
                foreach ($expired as $row) {
                    self::clearCartSpecificPrice((int) $row['id_cart'], (int) $row['id_product']);
                }
            }
        }

        $db->execute(
            'UPDATE `' . _DB_PREFIX_ . 'hdgite_reservation`
             SET `status` = "' . pSQL(self::STATUS_CANCELLED) . '", `date_upd` = NOW()
             WHERE `status` = "' . pSQL(self::STATUS_HOLD) . '"
               AND `hold_expires_at` IS NOT NULL
               AND `hold_expires_at` < NOW()'
        );
        $stats['expired_holds'] = (int) $db->Affected_Rows();

        // 2. Release expired pending-payment reservations (e.g. unpaid bankwire/check after timeout)
        $expiredPending = $db->executeS(
            'SELECT `id_reservation`, `id_order`, `notes`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation`
             WHERE `status` = "' . pSQL(self::STATUS_PENDING) . '"
               AND `hold_expires_at` IS NOT NULL
               AND `hold_expires_at` < NOW()',
            true,
            false
        );

        if (is_array($expiredPending) && !empty($expiredPending)) {
            $cfg = self::getGlobalConfig();
            $autoCancelOrder = !empty($cfg['pending_auto_cancel_order']);
            $cancelStateId = (int) Configuration::get('PS_OS_CANCELED');
            $alreadyCancelledStates = array_filter(array(
                $cancelStateId,
                (int) Configuration::get('PS_OS_REFUND'),
                (int) Configuration::get('PS_OS_ERROR'),
            ));
            $nowFr = date('d/m/Y à H\hi');

            foreach ($expiredPending as $row) {
                $resId = (int) $row['id_reservation'];
                $orderId = (int) $row['id_order'];

                // Safety check: if linked PrestaShop order was actually paid in the meantime, promote to confirmed!
                if ($orderId > 0) {
                    $order = new Order($orderId);
                    if (Validate::isLoadedObject($order) && ($order->hasBeenPaid() || (int) $order->valid === 1)) {
                        $db->update(
                            'hdgite_reservation',
                            array(
                                'status' => pSQL(self::STATUS_CONFIRMED),
                                'hold_expires_at' => null,
                                'date_upd' => date('Y-m-d H:i:s'),
                            ),
                            '`id_reservation` = ' . $resId,
                            1,
                            true
                        );
                        continue;
                    }
                }

                $existingNotes = trim((string) $row['notes']);
                $autoNote = 'Libération automatique le ' . $nowFr . ' (délai de règlement expiré)';
                $newNotes = $existingNotes !== '' ? ($existingNotes . "\n" . $autoNote) : $autoNote;

                $db->update(
                    'hdgite_reservation',
                    array(
                        'status' => pSQL(self::STATUS_CANCELLED),
                        'hold_expires_at' => null,
                        'notes' => pSQL($newNotes),
                        'date_upd' => date('Y-m-d H:i:s'),
                    ),
                    '`id_reservation` = ' . $resId,
                    1,
                    true
                );
                $stats['expired_pending']++;

                // Optionally cancel the linked PrestaShop order so order status matches released calendar dates
                if ($autoCancelOrder && $orderId > 0 && $cancelStateId > 0) {
                    try {
                        $order = new Order($orderId);
                        if (
                            Validate::isLoadedObject($order)
                            && !$order->hasBeenPaid()
                            && !(int) $order->valid
                            && !in_array((int) $order->current_state, $alreadyCancelledStates, true)
                        ) {
                            $history = new OrderHistory();
                            $history->id_order = $orderId;
                            $history->changeIdOrderState($cancelStateId, $order, true);
                            $history->addWithemail(true);
                            $stats['cancelled_orders']++;
                        }
                    } catch (Throwable $e) {
                        PrestaShopLogger::addLog(
                            'HD Gîte Manager auto-cancel order #' . $orderId . ' failed: ' . $e->getMessage(),
                            2,
                            null,
                            'Order',
                            $orderId
                        );
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * PrestaShop >= 8.1 supports actionProductPriceCalculation; 1.7.x - 8.0.x uses cart-scoped SpecificPrice.
     *
     * @return bool
     */
    public static function usesLegacySpecificPrice()
    {
        return version_compare(_PS_VERSION_, '8.1.0', '<');
    }

    /**
     * Sync a cart-scoped SpecificPrice for PrestaShop 1.7.x / 8.0.x.
     *
     * @param int   $cartId
     * @param int   $productId
     * @param float $totalPrice
     */
    public static function syncCartSpecificPrice($cartId, $productId, $totalPrice)
    {
        if ($cartId <= 0 || $productId <= 0) {
            return;
        }

        self::clearCartSpecificPrice($cartId, $productId);

        $sp = new SpecificPrice();
        $sp->id_product = (int) $productId;
        $sp->id_product_attribute = 0;
        $sp->id_shop = (int) Context::getContext()->shop->id;
        $sp->id_shop_group = 0;
        $sp->id_currency = 0;
        $sp->id_country = 0;
        $sp->id_group = 0;
        $sp->id_customer = 0;
        $sp->id_cart = (int) $cartId;
        $sp->price = round((float) $totalPrice, 6);
        $sp->from_quantity = 1;
        $sp->reduction = 0;
        $sp->reduction_tax = 1;
        $sp->reduction_type = 'amount';
        $sp->from = '0000-00-00 00:00:00';
        $sp->to = '0000-00-00 00:00:00';
        $sp->add();
    }

    /**
     * Remove cart-scoped SpecificPrice rows for a given cart/product.
     *
     * @param int $cartId
     * @param int $productId
     */
    public static function clearCartSpecificPrice($cartId, $productId = 0)
    {
        if ($cartId <= 0) {
            return;
        }
        $where = '`id_cart` = ' . (int) $cartId;
        if ($productId > 0) {
            $where .= ' AND `id_product` = ' . (int) $productId;
        }
        Db::getInstance()->delete('specific_price', $where);
    }

    /**
     * Fetch all lodgings.
     *
     * @param bool $activeOnly
     * @return array
     */
    public static function getLodgings($activeOnly = true)
    {
        $where = $activeOnly ? 'WHERE `active` = 1' : '';
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'hdgite_lodging` ' . $where . ' ORDER BY `position` ASC, `id_lodging` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * Fetch single lodging by ID.
     *
     * @param int $lodgingId
     * @return array|null
     */
    public static function getLodging($lodgingId)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'hdgite_lodging` WHERE `id_lodging` = ' . (int) $lodgingId
        );

        return (is_array($row) && !empty($row)) ? $row : null;
    }

    /**
     * Find lodging linked to a PrestaShop virtual product ID.
     *
     * @param int $productId
     * @return array|null
     */
    public static function getLodgingByProductId($productId)
    {
        if ((int) $productId <= 0) {
            return null;
        }
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'hdgite_lodging` WHERE `id_product` = ' . (int) $productId
        );

        return (is_array($row) && !empty($row)) ? $row : null;
    }

    /**
     * Fetch seasons (optionally filtered for a specific lodging + global id_lodging=0).
     *
     * @param int|null $lodgingId
     * @param bool     $activeOnly
     * @return array
     */
    public static function getSeasons($lodgingId = null, $activeOnly = true)
    {
        $conds = array();
        if ($activeOnly) {
            $conds[] = '`active` = 1';
        }
        if ($lodgingId !== null) {
            $conds[] = '`id_lodging` IN (0, ' . (int) $lodgingId . ')';
        }
        $where = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'hdgite_season` ' . $where . '
             ORDER BY `priority` DESC, `id_lodging` DESC, `date_start` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * Fetch optional extras (optionally filtered for a specific lodging + global id_lodging=0).
     *
     * @param int|null $lodgingId
     * @param bool     $activeOnly
     * @return array
     */
    public static function getExtras($lodgingId = null, $activeOnly = true)
    {
        $conds = array();
        if ($activeOnly) {
            $conds[] = '`active` = 1';
        }
        if ($lodgingId !== null) {
            $conds[] = '`id_lodging` IN (0, ' . (int) $lodgingId . ')';
        }
        $where = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'hdgite_extra` ' . $where . ' ORDER BY `position` ASC, `id_extra` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * Fetch reservations for Back-Office.
     *
     * @param int|null    $lodgingId
     * @param string|null $fromDate
     * @param string|null $toDate
     * @param bool        $includeCancelled
     * @return array
     */
    public static function getReservations($lodgingId = null, $fromDate = null, $toDate = null, $includeCancelled = false)
    {
        self::purgeExpiredHolds();

        $conds = array();
        if ($lodgingId !== null && (int) $lodgingId > 0) {
            $conds[] = 'r.`id_lodging` = ' . (int) $lodgingId;
        }
        if (!$includeCancelled) {
            $conds[] = 'r.`status` != "' . pSQL(self::STATUS_CANCELLED) . '"';
        }
        if ($fromDate !== null) {
            $conds[] = 'r.`check_out` >= "' . pSQL($fromDate) . '"';
        }
        if ($toDate !== null) {
            $conds[] = 'r.`check_in` <= "' . pSQL($toDate) . '"';
        }
        $where = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

        $rows = Db::getInstance()->executeS(
            'SELECT r.*, l.`name` AS `lodging_name`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             ' . $where . '
             ORDER BY r.`check_in` ASC, r.`id_reservation` DESC'
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * Return array of unavailable night dates (YYYY-MM-DD) for a lodging.
     *
     * @param int    $lodgingId
     * @param string $fromDate
     * @param string $toDate
     * @param int    $excludeCartId
     * @return array
     */
    public static function getUnavailableNights($lodgingId, $fromDate, $toDate, $excludeCartId = 0)
    {
        self::purgeExpiredHolds();

        $excludeSql = (int) $excludeCartId > 0
            ? ' AND NOT (`status` = "' . pSQL(self::STATUS_HOLD) . '" AND `id_cart` = ' . (int) $excludeCartId . ')'
            : '';

        $rows = Db::getInstance()->executeS(
            'SELECT `check_in`, `check_out`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation`
             WHERE `id_lodging` = ' . (int) $lodgingId . '
               AND `status` IN ("' . pSQL(self::STATUS_CONFIRMED) . '", "' . pSQL(self::STATUS_PENDING) . '", "' . pSQL(self::STATUS_BLOCKED) . '", "' . pSQL(self::STATUS_HOLD) . '")
               AND `check_out` > "' . pSQL($fromDate) . '"
               AND `check_in` < "' . pSQL($toDate) . '"' . $excludeSql,
            true,
            false
        );

        $nights = array();
        if (is_array($rows)) {
            $rangeStart = new DateTimeImmutable($fromDate);
            $rangeEnd = new DateTimeImmutable($toDate);
            foreach ($rows as $row) {
                $cur = new DateTimeImmutable($row['check_in']);
                $end = new DateTimeImmutable($row['check_out']);
                if ($cur < $rangeStart) {
                    $cur = $rangeStart;
                }
                while ($cur < $end && $cur <= $rangeEnd) {
                    $nights[$cur->format('Y-m-d')] = true;
                    $cur = $cur->modify('+1 day');
                }
            }
        }

        $list = array_keys($nights);
        sort($list);
        return $list;
    }

    /**
     * Check overlapping reservations for a specific lodging.
     *
     * @param int    $lodgingId
     * @param string $checkIn
     * @param string $checkOut
     * @param int    $excludeCartId
     * @param bool   $forUpdate
     * @return bool
     */
    public static function hasOverlap($lodgingId, $checkIn, $checkOut, $excludeCartId = 0, $forUpdate = false)
    {
        $excludeSql = (int) $excludeCartId > 0
            ? ' AND NOT (`status` = "' . pSQL(self::STATUS_HOLD) . '" AND `id_cart` = ' . (int) $excludeCartId . ')'
            : '';
        $lockSql = $forUpdate ? ' FOR UPDATE' : '';

        $sql = 'SELECT `id_reservation`
                FROM `' . _DB_PREFIX_ . 'hdgite_reservation`
                WHERE `id_lodging` = ' . (int) $lodgingId . '
                  AND (
                    `status` IN ("' . pSQL(self::STATUS_CONFIRMED) . '", "' . pSQL(self::STATUS_BLOCKED) . '")
                    OR (`status` IN ("' . pSQL(self::STATUS_HOLD) . '", "' . pSQL(self::STATUS_PENDING) . '") AND (`hold_expires_at` IS NULL OR `hold_expires_at` >= NOW()))
                  )
                  AND `check_in` < "' . pSQL($checkOut) . '"
                  AND `check_out` > "' . pSQL($checkIn) . '"'
                . $excludeSql
                . ' LIMIT 1' . $lockSql;

        // Use executeS(..., true, false) — never getValue() — so Db doesn't append LIMIT 1 after FOR UPDATE!
        $rows = Db::getInstance()->executeS($sql, true, false);
        return is_array($rows) && !empty($rows);
    }

    /**
     * Nightly rate resolution (specific season > global season > weekend rate > base rate).
     *
     * @param DateTimeImmutable $night
     * @param array             $lodging
     * @param array             $seasons
     * @return array
     */
    public static function getNightRate(DateTimeImmutable $night, array $lodging, array $seasons)
    {
        $dateStr = $night->format('Y-m-d');
        $dow = (int) $night->format('N');
        $isWeekend = ($dow === 5 || $dow === 6);

        foreach ($seasons as $season) {
            if ($dateStr >= $season['date_start'] && $dateStr <= $season['date_end']) {
                $price = (float) $season['price_per_night'];
                if ($isWeekend && $season['weekend_price'] !== null && (float) $season['weekend_price'] > 0) {
                    $price = (float) $season['weekend_price'];
                }
                return array(
                    'price' => round($price, 2),
                    'min_nights' => max(1, (int) $season['min_nights']),
                    'season_name' => (string) $season['name'],
                );
            }
        }

        $price = (float) $lodging['base_price'];
        if ($isWeekend && (float) $lodging['weekend_price'] > 0) {
            $price = (float) $lodging['weekend_price'];
        }

        return array(
            'price' => round($price, 2),
            'min_nights' => max(1, (int) $lodging['min_nights']),
            'season_name' => ($isWeekend && (float) $lodging['weekend_price'] > 0) ? 'Tarif week-end' : 'Tarif standard',
        );
    }

    /**
     * Calculate itemized quote for a stay in a given lodging.
     *
     * @param int    $lodgingId
     * @param string $checkInStr
     * @param string $checkOutStr
     * @param int    $adults
     * @param int    $children
     * @param array  $extraIds
     * @param int    $excludeCartId
     * @return array
     */
    public static function calculateQuote(
        $lodgingId,
        $checkInStr,
        $checkOutStr,
        $adults,
        $children,
        array $extraIds = array(),
        $excludeCartId = 0
    ) {
        self::purgeExpiredHolds();

        $lodging = self::getLodging((int) $lodgingId);
        if (!$lodging || !(int) $lodging['active']) {
            return array('ok' => false, 'error' => 'Hébergement introuvable ou indisponible.');
        }

        $checkIn = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $checkInStr);
        $checkOut = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $checkOutStr);
        if (!$checkIn || !$checkOut || $checkIn->format('Y-m-d') !== $checkInStr || $checkOut->format('Y-m-d') !== $checkOutStr) {
            return array('ok' => false, 'error' => 'Format de dates invalide.');
        }

        $today = new DateTimeImmutable('today');
        if ($checkIn < $today) {
            return array('ok' => false, 'error' => "La date d'arrivée ne peut pas être dans le passé.");
        }

        $nights = (int) $checkIn->diff($checkOut)->format('%r%a');
        if ($nights <= 0) {
            return array('ok' => false, 'error' => "La date de départ doit être postérieure à la date d'arrivée.");
        }

        $maxNights = max(1, (int) $lodging['max_nights']);
        if ($nights > $maxNights) {
            return array('ok' => false, 'error' => sprintf('La durée maximale de séjour est de %d nuits.', $maxNights));
        }

        $adults = (int) $adults;
        $children = (int) $children;
        $maxAdults = max(1, (int) $lodging['max_adults']);
        $maxChildren = max(0, (int) $lodging['max_children']);
        $maxGuests = max(1, (int) $lodging['max_guests']);

        if ($adults < 1 || $adults > $maxAdults) {
            return array('ok' => false, 'error' => sprintf("Le nombre d'adultes doit être compris entre 1 et %d.", $maxAdults));
        }
        if ($children < 0 || $children > $maxChildren) {
            return array('ok' => false, 'error' => sprintf("Le nombre d'enfants doit être compris entre 0 et %d.", $maxChildren));
        }
        $totalGuests = $adults + $children;
        if ($totalGuests > $maxGuests) {
            return array('ok' => false, 'error' => sprintf('La capacité maximale de ce gîte est de %d personnes.', $maxGuests));
        }

        if (self::hasOverlap((int) $lodgingId, $checkInStr, $checkOutStr, (int) $excludeCartId)) {
            return array('ok' => false, 'error' => 'Certaines nuits sélectionnées ne sont plus disponibles.');
        }

        $seasons = self::getSeasons((int) $lodgingId, true);
        $nightsBreakdown = array();
        $nightsTotal = 0.0;
        $requiredMinNights = max(1, (int) $lodging['min_nights']);

        $cur = $checkIn;
        while ($cur < $checkOut) {
            $rate = self::getNightRate($cur, $lodging, $seasons);
            $nightsTotal += $rate['price'];
            if ($rate['min_nights'] > $requiredMinNights) {
                $requiredMinNights = $rate['min_nights'];
            }
            $nightsBreakdown[] = array(
                'date' => $cur->format('Y-m-d'),
                'price' => $rate['price'],
                'season' => $rate['season_name'],
            );
            $cur = $cur->modify('+1 day');
        }

        if ($nights < $requiredMinNights) {
            return array(
                'ok' => false,
                'error' => sprintf('Un séjour minimum de %d nuits est requis sur cette période.', $requiredMinNights),
            );
        }

        $cleaningFee = round((float) $lodging['cleaning_fee'], 2);
        $touristTax = round((float) $lodging['tourist_tax'] * $adults * $nights, 2);

        $availableExtras = self::getExtras((int) $lodgingId, true);
        $extraIdsMap = array_flip(array_map('intval', $extraIds));
        $selectedExtras = array();
        $extrasTotal = 0.0;

        foreach ($availableExtras as $extra) {
            $eid = (int) $extra['id_extra'];
            if (!isset($extraIdsMap[$eid])) {
                continue;
            }
            $unitPrice = (float) $extra['price'];
            switch ($extra['pricing_type']) {
                case 'per_night':
                    $lineTotal = $unitPrice * $nights;
                    break;
                case 'per_person':
                    $lineTotal = $unitPrice * $totalGuests;
                    break;
                case 'per_person_night':
                    $lineTotal = $unitPrice * $totalGuests * $nights;
                    break;
                case 'per_stay':
                default:
                    $lineTotal = $unitPrice;
                    break;
            }
            $lineTotal = round($lineTotal, 2);
            $extrasTotal += $lineTotal;
            $selectedExtras[] = array(
                'id_extra' => $eid,
                'name' => (string) $extra['name'],
                'pricing_type' => (string) $extra['pricing_type'],
                'unit_price' => round($unitPrice, 2),
                'total' => $lineTotal,
            );
        }

        $nightsTotal = round($nightsTotal, 2);
        $extrasTotal = round($extrasTotal, 2);
        $totalPrice = round($nightsTotal + $cleaningFee + $touristTax + $extrasTotal, 2);

        $depositMode = isset($lodging['deposit_mode']) ? (string) $lodging['deposit_mode'] : self::DEPOSIT_MODE_NONE;
        $depositAmount = ($depositMode !== self::DEPOSIT_MODE_NONE && isset($lodging['deposit_amount']))
            ? round(max(0.0, (float) $lodging['deposit_amount']), 2)
            : 0.0;
        if ($depositAmount <= 0) {
            $depositMode = self::DEPOSIT_MODE_NONE;
        }

        return array(
            'ok' => true,
            'id_lodging' => (int) $lodgingId,
            'lodging_name' => (string) $lodging['name'],
            'id_product' => (int) $lodging['id_product'],
            'check_in' => $checkInStr,
            'check_out' => $checkOutStr,
            'nights' => $nights,
            'adults' => $adults,
            'children' => $children,
            'nights_total' => $nightsTotal,
            'nights_breakdown' => $nightsBreakdown,
            'cleaning_fee' => $cleaningFee,
            'tourist_tax' => $touristTax,
            'tourist_tax_unit' => (float) $lodging['tourist_tax'],
            'extras' => $selectedExtras,
            'extras_total' => $extrasTotal,
            'total_price' => $totalPrice,
            'deposit_amount' => $depositAmount,
            'deposit_mode' => $depositMode,
            'deposit_mode_label' => self::getDepositModeLabel($depositMode, true),
            'deposit_instructions' => isset($lodging['deposit_instructions']) ? (string) $lodging['deposit_instructions'] : '',
            'checkin_time' => (string) $lodging['checkin_time'],
            'checkout_time' => (string) $lodging['checkout_time'],
        );
    }

    /**
     * Transactionally lock dates for a cart during checkout (anti-double-booking).
     *
     * @param int    $cartId
     * @param int    $lodgingId
     * @param string $checkIn
     * @param string $checkOut
     * @param int    $adults
     * @param int    $children
     * @param array  $extraIds
     * @return array
     */
    public static function createOrUpdateHold(
        $cartId,
        $lodgingId,
        $checkIn,
        $checkOut,
        $adults,
        $children,
        array $extraIds = array()
    ) {
        $quote = self::calculateQuote($lodgingId, $checkIn, $checkOut, $adults, $children, $extraIds, $cartId);
        if (empty($quote['ok'])) {
            return $quote;
        }

        $global = self::getGlobalConfig();
        $holdMinutes = (int) $global['hold_minutes'];
        $expiresAt = (new DateTimeImmutable('+' . $holdMinutes . ' minutes'))->format('Y-m-d H:i:s');
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $db = Db::getInstance();

        $db->execute('START TRANSACTION');
        try {
            if (self::hasOverlap((int) $lodgingId, $checkIn, $checkOut, (int) $cartId, true)) {
                $db->execute('ROLLBACK');
                return array('ok' => false, 'error' => 'Ces dates viennent tout juste d’être réservées. Merci de choisir une autre période.');
            }

            $db->execute(
                'DELETE FROM `' . _DB_PREFIX_ . 'hdgite_reservation`
                 WHERE `id_cart` = ' . (int) $cartId . ' AND `status` = "' . pSQL(self::STATUS_HOLD) . '"'
            );

            $depAmount = isset($quote['deposit_amount']) ? round((float) $quote['deposit_amount'], 2) : 0.0;
            $depMode = isset($quote['deposit_mode']) ? (string) $quote['deposit_mode'] : self::DEPOSIT_MODE_NONE;
            $depStatus = ($depAmount > 0 && $depMode !== self::DEPOSIT_MODE_NONE) ? self::DEPOSIT_STATUS_PENDING : self::DEPOSIT_STATUS_NONE;

            $ok = $db->insert('hdgite_reservation', array(
                'id_lodging' => (int) $lodgingId,
                'id_cart' => (int) $cartId,
                'id_order' => null,
                'id_customer' => null,
                'check_in' => pSQL($checkIn),
                'check_out' => pSQL($checkOut),
                'adults' => (int) $adults,
                'children' => (int) $children,
                'nights' => (int) $quote['nights'],
                'nights_total' => (float) $quote['nights_total'],
                'cleaning_fee' => (float) $quote['cleaning_fee'],
                'tourist_tax' => (float) $quote['tourist_tax'],
                'extras_total' => (float) $quote['extras_total'],
                'extras_json' => pSQL(json_encode($quote['extras'])),
                'total_price' => (float) $quote['total_price'],
                'deposit_amount' => $depAmount,
                'deposit_mode' => pSQL($depMode),
                'deposit_status' => pSQL($depStatus),
                'status' => pSQL(self::STATUS_HOLD),
                'hold_expires_at' => pSQL($expiresAt),
                'date_add' => pSQL($now),
                'date_upd' => pSQL($now),
            ), true);

            if (!$ok) {
                $db->execute('ROLLBACK');
                return array('ok' => false, 'error' => "Impossible d'enregistrer le blocage temporaire.");
            }

            $reservationId = (int) $db->Insert_ID();
            $db->execute('COMMIT');

            // Legacy PS 1.7.x - 8.0.x dynamic cart price support
            if (self::usesLegacySpecificPrice()) {
                self::syncCartSpecificPrice((int) $cartId, (int) $quote['id_product'], (float) $quote['total_price']);
            }

            $quote['id_reservation'] = $reservationId;
            $quote['hold_expires_at'] = $expiresAt;
            return $quote;
        } catch (Exception $e) {
            $db->execute('ROLLBACK');
            return array('ok' => false, 'error' => 'Erreur lors de la réservation : ' . $e->getMessage());
        }
    }

    /**
     * Get reservation by primary ID.
     *
     * @param int $reservationId
     * @return array|null
     */
    public static function getReservationById($reservationId)
    {
        if ((int) $reservationId <= 0) {
            return null;
        }

        $row = Db::getInstance()->getRow(
            'SELECT r.*, l.`name` AS `lodging_name`, l.`id_product`, l.`checkin_time`, l.`checkout_time`,
                    l.`deposit_external_url`, l.`deposit_instructions`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             WHERE r.`id_reservation` = ' . (int) $reservationId,
            false
        );

        if (!is_array($row) || empty($row)) {
            return null;
        }

        $decoded = !empty($row['extras_json']) ? json_decode((string) $row['extras_json'], true) : array();
        $row['extras'] = is_array($decoded) ? $decoded : array();
        return $row;
    }

    /**
     * Get reservation linked to a cart.
     *
     * @param int $cartId
     * @return array|null
     */
    public static function getReservationByCartId($cartId)
    {
        if ((int) $cartId <= 0) {
            return null;
        }

        $row = Db::getInstance()->getRow(
            'SELECT r.*, l.`name` AS `lodging_name`, l.`id_product`, l.`checkin_time`, l.`checkout_time`,
                    l.`deposit_external_url`, l.`deposit_instructions`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             WHERE r.`id_cart` = ' . (int) $cartId . '
               AND r.`status` IN ("' . pSQL(self::STATUS_HOLD) . '", "' . pSQL(self::STATUS_PENDING) . '", "' . pSQL(self::STATUS_CONFIRMED) . '")
             ORDER BY r.`id_reservation` DESC',
            false
        );

        if (!is_array($row) || empty($row)) {
            return null;
        }

        $decoded = !empty($row['extras_json']) ? json_decode((string) $row['extras_json'], true) : array();
        $row['extras'] = is_array($decoded) ? $decoded : array();
        return $row;
    }

    /**
     * Get reservation linked to an order.
     *
     * @param int $orderId
     * @return array|null
     */
    public static function getReservationByOrderId($orderId)
    {
        if ((int) $orderId <= 0) {
            return null;
        }

        $row = Db::getInstance()->getRow(
            'SELECT r.*, l.`name` AS `lodging_name`, l.`deposit_external_url`, l.`deposit_instructions`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             WHERE r.`id_order` = ' . (int) $orderId . '
             ORDER BY r.`id_reservation` DESC',
            false
        );

        if (!is_array($row) || empty($row)) {
            return null;
        }

        $decoded = !empty($row['extras_json']) ? json_decode((string) $row['extras_json'], true) : array();
        $row['extras'] = is_array($decoded) ? $decoded : array();
        return $row;
    }

    /**
     * Attach validated PrestaShop order to the cart reservation:
     *  - Paid order (CB / Stripe / PayPal instant) -> STATUS_CONFIRMED (no expiration)
     *  - Awaiting payment (bankwire / check / deferred) -> STATUS_PENDING with configurable auto-release timeout
     *
     * @param int    $cartId
     * @param int    $orderId
     * @param int    $customerId
     * @param string $guestName
     * @param string $guestEmail
     * @param string $guestPhone
     * @param bool   $isPaid
     * @return bool
     */
    public static function confirmOrderReservation($cartId, $orderId, $customerId, $guestName, $guestEmail, $guestPhone = '', $isPaid = true)
    {
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $status = $isPaid ? self::STATUS_CONFIRMED : self::STATUS_PENDING;
        $expiresAt = null;

        if (!$isPaid) {
            $cfg = self::getGlobalConfig();
            $timeoutHours = (int) $cfg['pending_timeout_hours'];
            if ($timeoutHours > 0) {
                $expiresAt = (new DateTimeImmutable('+' . $timeoutHours . ' hours'))->format('Y-m-d H:i:s');
            }
        }

        return Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'id_order' => (int) $orderId,
                'id_customer' => (int) $customerId,
                'status' => pSQL($status),
                'hold_expires_at' => $expiresAt !== null ? pSQL($expiresAt) : null,
                'guest_name' => pSQL($guestName),
                'guest_email' => pSQL($guestEmail),
                'guest_phone' => pSQL($guestPhone),
                'date_upd' => pSQL($now),
            ),
            '`id_cart` = ' . (int) $cartId . ' AND `status` IN ("' . pSQL(self::STATUS_HOLD) . '", "' . pSQL(self::STATUS_PENDING) . '", "' . pSQL(self::STATUS_CONFIRMED) . '")',
            1,
            true
        );
    }

    /**
     * Promote a pending/hold reservation to confirmed once payment is received.
     *
     * @param int $orderId
     * @return bool
     */
    public static function markOrderReservationPaid($orderId)
    {
        if ((int) $orderId <= 0) {
            return false;
        }
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'status' => pSQL(self::STATUS_CONFIRMED),
                'hold_expires_at' => null,
                'date_upd' => pSQL($now),
            ),
            '`id_order` = ' . (int) $orderId . ' AND `status` IN ("' . pSQL(self::STATUS_HOLD) . '", "' . pSQL(self::STATUS_PENDING) . '")',
            1,
            true
        );
    }

    /**
     * Manually confirm a pending reservation from Back-Office.
     *
     * @param int $reservationId
     * @return bool
     */
    public static function confirmReservationById($reservationId)
    {
        if ((int) $reservationId <= 0) {
            return false;
        }
        return Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'status' => pSQL(self::STATUS_CONFIRMED),
                'hold_expires_at' => null,
                'date_upd' => date('Y-m-d H:i:s'),
            ),
            '`id_reservation` = ' . (int) $reservationId,
            1,
            true
        );
    }

    /**
     * Cancel reservation when order is cancelled or refunded.
     *
     * @param int $orderId
     * @return bool
     */
    public static function cancelOrderReservation($orderId)
    {
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'status' => pSQL(self::STATUS_CANCELLED),
                'hold_expires_at' => null,
                'date_upd' => pSQL($now),
            ),
            '`id_order` = ' . (int) $orderId,
            0,
            true
        );
    }

    /**
     * One-time / upgrade reconciliation: move any legacy 'confirmed' reservation whose linked PrestaShop order
     * is still awaiting payment (unpaid & not cancelled) into 'pending' status with configured timeout.
     *
     * @return int Number of updated reservations
     */
    public static function syncUnpaidOrdersToPending()
    {
        $db = Db::getInstance();
        $cfg = self::getGlobalConfig();
        $timeoutHours = (int) $cfg['pending_timeout_hours'];
        $cancelledIds = array_filter(array(
            (int) Configuration::get('PS_OS_CANCELED'),
            (int) Configuration::get('PS_OS_REFUND'),
            (int) Configuration::get('PS_OS_ERROR'),
        ));

        $rows = $db->executeS(
            'SELECT r.`id_reservation`, r.`id_order`, r.`date_add`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = r.`id_order`
             WHERE r.`status` = "' . pSQL(self::STATUS_CONFIRMED) . '"
               AND r.`id_order` IS NOT NULL
               AND r.`id_order` > 0
               AND o.`valid` = 0',
            true,
            false
        );

        $updated = 0;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $order = new Order((int) $row['id_order']);
                if (!Validate::isLoadedObject($order)) {
                    continue;
                }
                if ($order->hasBeenPaid() || in_array((int) $order->current_state, $cancelledIds, true)) {
                    continue;
                }

                $expiresAt = null;
                if ($timeoutHours > 0) {
                    $baseTs = strtotime((string) $row['date_add']);
                    $candidateTs = ($baseTs !== false) ? ($baseTs + ($timeoutHours * 3600)) : 0;
                    // Never expire immediately on upgrade — guarantee at least the configured window from now if already elapsed
                    $finalTs = ($candidateTs > time()) ? $candidateTs : (time() + ($timeoutHours * 3600));
                    $expiresAt = date('Y-m-d H:i:s', $finalTs);
                }

                $db->update(
                    'hdgite_reservation',
                    array(
                        'status' => pSQL(self::STATUS_PENDING),
                        'hold_expires_at' => $expiresAt !== null ? pSQL($expiresAt) : null,
                        'date_upd' => date('Y-m-d H:i:s'),
                    ),
                    '`id_reservation` = ' . (int) $row['id_reservation'],
                    1,
                    true
                );
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * Send payment reminder e-mail to the guest for a booking in STATUS_PENDING.
     *
     * @param int $reservationId
     * @return array
     */
    public static function sendPendingReminder($reservationId)
    {
        $res = self::getReservationById((int) $reservationId);
        if ($res === null) {
            return array('ok' => false, 'error' => 'Réservation introuvable.');
        }
        if ($res['status'] !== self::STATUS_PENDING) {
            return array('ok' => false, 'error' => 'La relance n’est disponible que pour les réservations en attente de confirmation.');
        }

        $toEmail = trim((string) $res['guest_email']);
        $toName = trim((string) $res['guest_name']);
        $orderRef = !empty($res['id_order']) ? ('#' . (int) $res['id_order']) : ('Réservation #' . (int) $res['id_reservation']);
        $idLang = (int) (Context::getContext()->language ? Context::getContext()->language->id : Configuration::get('PS_LANG_DEFAULT'));
        $idShop = (int) (Context::getContext()->shop ? Context::getContext()->shop->id : Configuration::get('PS_SHOP_DEFAULT'));

        if ((int) $res['id_order'] > 0) {
            $order = new Order((int) $res['id_order']);
            if (Validate::isLoadedObject($order)) {
                if (!empty($order->reference)) {
                    $orderRef = $order->reference . ' (#' . (int) $order->id . ')';
                }
                if ((int) $order->id_lang > 0) {
                    $idLang = (int) $order->id_lang;
                }
                if ((int) $order->id_shop > 0) {
                    $idShop = (int) $order->id_shop;
                }
                if ($toEmail === '' && (int) $order->id_customer > 0) {
                    $customer = new Customer((int) $order->id_customer);
                    if (Validate::isLoadedObject($customer)) {
                        $toEmail = trim((string) $customer->email);
                        if ($toName === '') {
                            $toName = trim($customer->firstname . ' ' . $customer->lastname);
                        }
                    }
                }
            }
        } elseif ($toEmail === '' && (int) $res['id_customer'] > 0) {
            $customer = new Customer((int) $res['id_customer']);
            if (Validate::isLoadedObject($customer)) {
                $toEmail = trim((string) $customer->email);
                if ($toName === '') {
                    $toName = trim($customer->firstname . ' ' . $customer->lastname);
                }
            }
        }

        if ($toEmail === '' || !Validate::isEmail($toEmail)) {
            return array('ok' => false, 'error' => 'Aucune adresse e-mail valide n’est associée à cette réservation.');
        }

        $cfg = self::getGlobalConfig();
        $shopName = (string) (Configuration::get('PS_SHOP_NAME', null, null, $idShop) ?: 'Notre gîte');
        $shopUrl = Tools::getShopDomainSsl(true) . __PS_BASE_URI__;
        $contactEmail = $cfg['contact_email'] ?: (string) Configuration::get('PS_SHOP_EMAIL', null, null, $idShop);
        $contactPhone = trim((string) $cfg['contact_phone']);

        // Pick existing mail language directory (fr or en fallback)
        $mailDir = _PS_MODULE_DIR_ . 'hdgitemanager/mails/';
        $iso = Language::getIsoById($idLang);
        if (!$iso || !is_file($mailDir . $iso . '/pending_reminder.html')) {
            $frId = (int) Language::getIdByIso('fr');
            if ($frId > 0 && is_file($mailDir . 'fr/pending_reminder.html')) {
                $idLang = $frId;
                $iso = 'fr';
            } else {
                $enId = (int) Language::getIdByIso('en');
                if ($enId > 0) {
                    $idLang = $enId;
                }
                $iso = 'en';
            }
        }

        $isFr = ($iso === 'fr');
        $guestsLabel = (int) $res['adults'] . ($isFr ? ' adulte(s)' : ' adult(s)');
        if ((int) $res['children'] > 0) {
            $guestsLabel .= ', ' . (int) $res['children'] . ($isFr ? ' enfant(s)' : ' child(ren)');
        }

        if (!empty($res['hold_expires_at'])) {
            $expFr = self::formatDateTimeFr((string) $res['hold_expires_at']);
            $deadlineNotice = $isFr
                ? ('Vos dates sont maintenues en option jusqu’au ' . $expFr . '. Sans réception de votre règlement d’ici cette échéance, la période sera automatiquement libérée.')
                : ('Your dates are held until ' . $expFr . '. Without payment by this deadline, the dates will be automatically released.');
        } else {
            $deadlineNotice = $isFr
                ? 'Merci de procéder au règlement afin que nous puissions confirmer définitivement vos dates de séjour.'
                : 'Please complete your payment so we can definitively confirm your stay dates.';
        }

        $subject = $isFr
            ? ('Rappel de règlement — ' . (string) $res['lodging_name'] . ' (' . self::formatDateFr((string) $res['check_in']) . ' → ' . self::formatDateFr((string) $res['check_out']) . ')')
            : ('Payment reminder — ' . (string) $res['lodging_name'] . ' (' . self::formatDateFr((string) $res['check_in']) . ' → ' . self::formatDateFr((string) $res['check_out']) . ')');

        $vars = array(
            '{guest_name}' => $toName ?: ($isFr ? 'Client' : 'Guest'),
            '{lodging_name}' => (string) ($res['lodging_name'] ?: $shopName),
            '{check_in}' => self::formatDateFr((string) $res['check_in']),
            '{check_out}' => self::formatDateFr((string) $res['check_out']),
            '{nights}' => (string) (int) $res['nights'],
            '{guests_label}' => $guestsLabel,
            '{total_price}' => number_format((float) $res['total_price'], 2, ',', ' ') . ' €',
            '{order_ref}' => $orderRef,
            '{deadline_notice}' => $deadlineNotice,
            '{contact_email}' => $contactEmail,
            '{contact_phone_html}' => $contactPhone !== '' ? (' ou par téléphone au <strong>' . htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8') . '</strong>') : '',
            '{contact_phone_txt}' => $contactPhone !== '' ? (' / ' . $contactPhone) : '',
            '{accent_color}' => $cfg['accent_color'],
            '{shop_name}' => $shopName,
            '{shop_url}' => $shopUrl,
        );

        try {
            $sent = (bool) Mail::Send(
                $idLang,
                'pending_reminder',
                $subject,
                $vars,
                $toEmail,
                $toName ?: null,
                null,
                null,
                null,
                null,
                $mailDir,
                false,
                $idShop
            );
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('HD Gîte Manager reminder mail error (res #' . (int) $reservationId . '): ' . $e->getMessage(), 3);
            return array('ok' => false, 'error' => 'Erreur d’envoi e-mail : ' . $e->getMessage());
        }

        if (!$sent) {
            return array('ok' => false, 'error' => 'L’envoi de l’e-mail de relance a échoué (vérifiez la configuration SMTP de PrestaShop).');
        }

        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'hdgite_reservation`
             SET `reminder_count` = `reminder_count` + 1,
                 `last_reminder_at` = NOW(),
                 `date_upd` = NOW()
             WHERE `id_reservation` = ' . (int) $reservationId
        );

        return array('ok' => true, 'email' => $toEmail);
    }

    /**
     * Generate RFC 5545 iCal feed (global or filtered to 1 lodging).
     *
     * @param int $lodgingId
     * @return string
     */
    public static function generateIcal($lodgingId = 0)
    {
        self::purgeExpiredHolds();

        $calName = (string) Configuration::get('PS_SHOP_NAME');
        $whereLodging = '';
        if ((int) $lodgingId > 0) {
            $lodging = self::getLodging((int) $lodgingId);
            if ($lodging) {
                $calName = (string) $lodging['name'];
            }
            $whereLodging = ' AND r.`id_lodging` = ' . (int) $lodgingId;
        }

        $rows = Db::getInstance()->executeS(
            'SELECT r.*, l.`name` AS `lodging_name`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             WHERE r.`status` IN ("' . pSQL(self::STATUS_CONFIRMED) . '", "' . pSQL(self::STATUS_PENDING) . '", "' . pSQL(self::STATUS_BLOCKED) . '")'
            . $whereLodging . '
             ORDER BY r.`check_in` ASC',
            true,
            false
        );

        $domain = (string) (Configuration::get('PS_SHOP_DOMAIN') ?: 'prestashop.local');
        $lines = array(
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Herve D//HD Gite Manager//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escapeIcal($calName),
            'X-WR-TIMEZONE:Europe/Paris',
        );

        $dtStamp = gmdate('Ymd\THis\Z');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $uid = 'hdgite-' . (int) $row['id_reservation'] . '@' . $domain;
                $start = str_replace('-', '', (string) $row['check_in']);
                $end = str_replace('-', '', (string) $row['check_out']);
                $prefix = ((int) $lodgingId === 0 && !empty($row['lodging_name'])) ? ('[' . $row['lodging_name'] . '] ') : '';
                if ($row['status'] === self::STATUS_BLOCKED) {
                    $summary = $prefix . 'Bloqué — ' . ($row['notes'] ?: 'Indisponible');
                    $icalStatus = 'CONFIRMED';
                } elseif ($row['status'] === self::STATUS_PENDING) {
                    $summary = $prefix . '[En attente] Réservé — ' . ($row['guest_name'] ?: ('Commande #' . (int) $row['id_order']));
                    $icalStatus = 'TENTATIVE';
                } else {
                    $summary = $prefix . 'Réservé — ' . ($row['guest_name'] ?: ('Commande #' . (int) $row['id_order']));
                    $icalStatus = 'CONFIRMED';
                }
                $desc = sprintf(
                    '%d nuit(s), %d adulte(s), %d enfant(s) — Total : %s EUR%s',
                    (int) $row['nights'],
                    (int) $row['adults'],
                    (int) $row['children'],
                    number_format((float) $row['total_price'], 2, ',', ' '),
                    !empty($row['notes']) ? ' | ' . $row['notes'] : ''
                );

                $lines[] = 'BEGIN:VEVENT';
                $lines[] = 'UID:' . $uid;
                $lines[] = 'DTSTAMP:' . $dtStamp;
                $lines[] = 'DTSTART;VALUE=DATE:' . $start;
                $lines[] = 'DTEND;VALUE=DATE:' . $end;
                $lines[] = 'SUMMARY:' . self::escapeIcal($summary);
                $lines[] = 'DESCRIPTION:' . self::escapeIcal($desc);
                $lines[] = 'STATUS:' . $icalStatus;
                $lines[] = 'END:VEVENT';
            }
        }

        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * @param string $text
     * @return string
     */
    private static function escapeIcal($text)
    {
        return str_replace(array('\\', ';', ',', "\r\n", "\n", "\r"), array('\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'), (string) $text);
    }

    /**
     * Format YYYY-MM-DD as DD/MM/YYYY.
     *
     * @param string $ymd
     * @return string
     */
    public static function formatDateFr($ymd)
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $ymd);
        return $dt ? $dt->format('d/m/Y') : (string) $ymd;
    }

    /**
     * Format YYYY-MM-DD HH:MM:SS as DD/MM/YYYY à HHhMM.
     *
     * @param string|null $ymdHis
     * @return string
     */
    public static function formatDateTimeFr($ymdHis)
    {
        if (empty($ymdHis)) {
            return '';
        }
        $ts = strtotime((string) $ymdHis);
        return $ts !== false ? date('d/m/Y à H\hi', $ts) : (string) $ymdHis;
    }

    /**
     * Human French label for reservation status.
     *
     * @param string $status
     * @return string
     */
    public static function getStatusLabel($status)
    {
        switch ($status) {
            case self::STATUS_CONFIRMED:
                return 'Confirmée';
            case self::STATUS_PENDING:
                return 'En attente de confirmation';
            case self::STATUS_BLOCKED:
                return 'Bloqué';
            case self::STATUS_HOLD:
                return 'Paiement en cours';
            case self::STATUS_CANCELLED:
            default:
                return 'Annulée';
        }
    }

    /**
     * Human label for security deposit collection mode.
     *
     * @param string $mode
     * @param bool   $isFr
     * @return string
     */
    public static function getDepositModeLabel($mode, $isFr = true)
    {
        switch ($mode) {
            case self::DEPOSIT_MODE_ONSITE:
                return $isFr ? 'Chèque non encaissé / espèces à l’arrivée' : 'Uncashed check / cash on arrival';
            case self::DEPOSIT_MODE_TRANSFER:
                return $isFr ? 'Virement bancaire avant l’arrivée' : 'Bank transfer before arrival';
            case self::DEPOSIT_MODE_EXTERNAL:
                return $isFr ? 'Empreinte CB sans débit (lien sécurisé)' : 'Card hold without debit (secure link)';
            case self::DEPOSIT_MODE_NONE:
            default:
                return $isFr ? 'Aucune caution' : 'No deposit';
        }
    }

    /**
     * Human French label for security deposit status.
     *
     * @param string $status
     * @return string
     */
    public static function getDepositStatusLabel($status)
    {
        switch ($status) {
            case self::DEPOSIT_STATUS_PENDING:
                return 'À recevoir';
            case self::DEPOSIT_STATUS_RECEIVED:
                return 'Reçue / Active';
            case self::DEPOSIT_STATUS_RETURNED:
                return 'Restituée';
            case self::DEPOSIT_STATUS_RETAINED:
                return 'Retenue';
            case self::DEPOSIT_STATUS_NONE:
            default:
                return 'Aucune';
        }
    }

    /**
     * Resolve recipient email, name, order reference, lang & shop for any reservation.
     *
     * @param array $res
     * @return array
     */
    private static function resolveReservationRecipient(array $res)
    {
        $toEmail = trim((string) $res['guest_email']);
        $toName = trim((string) $res['guest_name']);
        $orderRef = !empty($res['id_order']) ? ('#' . (int) $res['id_order']) : ('Réservation #' . (int) $res['id_reservation']);
        $idLang = (int) (Context::getContext()->language ? Context::getContext()->language->id : Configuration::get('PS_LANG_DEFAULT'));
        $idShop = (int) (Context::getContext()->shop ? Context::getContext()->shop->id : Configuration::get('PS_SHOP_DEFAULT'));

        if ((int) $res['id_order'] > 0) {
            $order = new Order((int) $res['id_order']);
            if (Validate::isLoadedObject($order)) {
                if (!empty($order->reference)) {
                    $orderRef = $order->reference . ' (#' . (int) $order->id . ')';
                }
                if ((int) $order->id_lang > 0) {
                    $idLang = (int) $order->id_lang;
                }
                if ((int) $order->id_shop > 0) {
                    $idShop = (int) $order->id_shop;
                }
                if ($toEmail === '' && (int) $order->id_customer > 0) {
                    $customer = new Customer((int) $order->id_customer);
                    if (Validate::isLoadedObject($customer)) {
                        $toEmail = trim((string) $customer->email);
                        if ($toName === '') {
                            $toName = trim($customer->firstname . ' ' . $customer->lastname);
                        }
                    }
                }
            }
        } elseif ($toEmail === '' && (int) $res['id_customer'] > 0) {
            $customer = new Customer((int) $res['id_customer']);
            if (Validate::isLoadedObject($customer)) {
                $toEmail = trim((string) $customer->email);
                if ($toName === '') {
                    $toName = trim($customer->firstname . ' ' . $customer->lastname);
                }
            }
        }

        return array(
            'email' => $toEmail,
            'name' => $toName,
            'order_ref' => $orderRef,
            'id_lang' => $idLang,
            'id_shop' => $idShop,
        );
    }

    /**
     * Pick mail language available in mails/ directory (fr or en fallback).
     *
     * @param int    $idLang
     * @param string $template
     * @return array
     */
    private static function resolveMailLang($idLang, $template)
    {
        $mailDir = _PS_MODULE_DIR_ . 'hdgitemanager/mails/';
        $iso = Language::getIsoById((int) $idLang);
        if (!$iso || !is_file($mailDir . $iso . '/' . $template . '.html')) {
            $frId = (int) Language::getIdByIso('fr');
            if ($frId > 0 && is_file($mailDir . 'fr/' . $template . '.html')) {
                return array('id_lang' => $frId, 'iso' => 'fr', 'dir' => $mailDir);
            }
            $enId = (int) Language::getIdByIso('en');
            return array('id_lang' => $enId > 0 ? $enId : (int) $idLang, 'iso' => 'en', 'dir' => $mailDir);
        }
        return array('id_lang' => (int) $idLang, 'iso' => (string) $iso, 'dir' => $mailDir);
    }

    /**
     * Send security deposit request e-mail to the guest (manual 1-click or auto CRON J-X).
     *
     * @param int $reservationId
     * @return array
     */
    public static function sendDepositRequest($reservationId)
    {
        $res = self::getReservationById((int) $reservationId);
        if ($res === null) {
            return array('ok' => false, 'error' => 'Réservation introuvable.');
        }
        $depAmount = round((float) (isset($res['deposit_amount']) ? $res['deposit_amount'] : 0), 2);
        if ($depAmount <= 0 || $res['deposit_status'] === self::DEPOSIT_STATUS_NONE) {
            return array('ok' => false, 'error' => 'Aucune caution n’est configurée sur cette réservation.');
        }

        $rec = self::resolveReservationRecipient($res);
        if ($rec['email'] === '' || !Validate::isEmail($rec['email'])) {
            return array('ok' => false, 'error' => 'Aucune adresse e-mail valide n’est associée à cette réservation.');
        }

        $ml = self::resolveMailLang($rec['id_lang'], 'deposit_request');
        $isFr = ($ml['iso'] === 'fr');
        $cfg = self::getGlobalConfig();
        $shopName = (string) (Configuration::get('PS_SHOP_NAME', null, null, $rec['id_shop']) ?: 'Notre gîte');
        $shopUrl = Tools::getShopDomainSsl(true) . __PS_BASE_URI__;
        $contactEmail = $cfg['contact_email'] ?: (string) Configuration::get('PS_SHOP_EMAIL', null, null, $rec['id_shop']);
        $contactPhone = trim((string) $cfg['contact_phone']);

        $instructions = trim((string) (isset($res['deposit_instructions']) ? $res['deposit_instructions'] : ''));
        $instructionsHtml = $instructions !== ''
            ? ('<div style="background:#fff8e6;border:1px solid #f0d58c;border-radius:8px;padding:14px 16px;margin:0 0 18px;color:#5c4200;"><strong>Modalités :</strong><br>' . nl2br(htmlspecialchars($instructions, ENT_QUOTES, 'UTF-8')) . '</div>')
            : '';
        $instructionsTxt = $instructions !== '' ? ("\nModalités : " . $instructions . "\n") : '';

        $extUrl = trim((string) (isset($res['deposit_external_url']) ? $res['deposit_external_url'] : ''));
        $linkBtnHtml = '';
        $linkTxt = '';
        if ($extUrl !== '' && preg_match('#^https?://#i', $extUrl)) {
            $ctaLabel = $isFr ? 'Déposer ma caution sécurisée' : 'Complete my security deposit';
            $linkBtnHtml = '<p style="text-align:center;margin:20px 0;"><a href="' . htmlspecialchars($extUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:' . htmlspecialchars($cfg['secondary_color'], ENT_QUOTES, 'UTF-8') . ';color:#ffffff;text-decoration:none;font-weight:700;padding:13px 24px;border-radius:8px;">' . $ctaLabel . '</a></p>';
            $linkTxt = "\n" . ($isFr ? 'Lien sécurisé pour déposer votre caution : ' : 'Secure deposit link: ') . $extUrl . "\n";
        }

        $depMode = isset($res['deposit_mode']) ? (string) $res['deposit_mode'] : self::DEPOSIT_MODE_ONSITE;
        $depAmountFmt = number_format($depAmount, 2, ',', ' ') . ' €';
        $subject = $isFr
            ? ('Dépôt de garantie (' . $depAmountFmt . ') — ' . (string) $res['lodging_name'])
            : ('Security deposit (' . $depAmountFmt . ') — ' . (string) $res['lodging_name']);

        $vars = array(
            '{guest_name}' => $rec['name'] ?: ($isFr ? 'Client' : 'Guest'),
            '{lodging_name}' => (string) ($res['lodging_name'] ?: $shopName),
            '{check_in}' => self::formatDateFr((string) $res['check_in']),
            '{check_out}' => self::formatDateFr((string) $res['check_out']),
            '{nights}' => (string) (int) $res['nights'],
            '{deposit_amount}' => $depAmountFmt,
            '{deposit_mode_label}' => self::getDepositModeLabel($depMode, $isFr),
            '{order_ref}' => $rec['order_ref'],
            '{deposit_instructions_html}' => $instructionsHtml,
            '{deposit_instructions_txt}' => $instructionsTxt,
            '{deposit_link_button_html}' => $linkBtnHtml,
            '{deposit_link_txt}' => $linkTxt,
            '{contact_email}' => $contactEmail,
            '{contact_phone_html}' => $contactPhone !== '' ? (' ou par téléphone au <strong>' . htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8') . '</strong>') : '',
            '{contact_phone_txt}' => $contactPhone !== '' ? (' / ' . $contactPhone) : '',
            '{accent_color}' => $cfg['accent_color'],
            '{shop_name}' => $shopName,
            '{shop_url}' => $shopUrl,
        );

        try {
            $sent = (bool) Mail::Send(
                $ml['id_lang'],
                'deposit_request',
                $subject,
                $vars,
                $rec['email'],
                $rec['name'] ?: null,
                null,
                null,
                null,
                null,
                $ml['dir'],
                false,
                $rec['id_shop']
            );
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('HD Gîte Manager deposit request mail error (res #' . (int) $reservationId . '): ' . $e->getMessage(), 3);
            return array('ok' => false, 'error' => 'Erreur d’envoi e-mail : ' . $e->getMessage());
        }

        if (!$sent) {
            return array('ok' => false, 'error' => 'L’envoi de la demande de caution a échoué (vérifiez la configuration SMTP).');
        }

        Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'deposit_requested_at' => date('Y-m-d H:i:s'),
                'date_upd' => date('Y-m-d H:i:s'),
            ),
            '`id_reservation` = ' . (int) $reservationId,
            1,
            true
        );

        return array('ok' => true, 'email' => $rec['email']);
    }

    /**
     * Mark security deposit as received / active (with optional check/wire/Swikly reference).
     *
     * @param int    $reservationId
     * @param string $reference
     * @return bool
     */
    public static function markDepositReceived($reservationId, $reference = '')
    {
        $now = date('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'deposit_status' => pSQL(self::DEPOSIT_STATUS_RECEIVED),
                'deposit_reference' => pSQL(trim((string) $reference)),
                'deposit_retained_amount' => 0.00,
                'deposit_updated_at' => pSQL($now),
                'date_upd' => pSQL($now),
            ),
            '`id_reservation` = ' . (int) $reservationId,
            1,
            true
        );
    }

    /**
     * Mark security deposit as fully returned / released, and optionally email the guest.
     *
     * @param int  $reservationId
     * @param bool $sendEmail
     * @return array
     */
    public static function markDepositReturned($reservationId, $sendEmail = true)
    {
        $res = self::getReservationById((int) $reservationId);
        if ($res === null) {
            return array('ok' => false, 'error' => 'Réservation introuvable.');
        }

        $now = date('Y-m-d H:i:s');
        Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'deposit_status' => pSQL(self::DEPOSIT_STATUS_RETURNED),
                'deposit_retained_amount' => 0.00,
                'deposit_updated_at' => pSQL($now),
                'date_upd' => pSQL($now),
            ),
            '`id_reservation` = ' . (int) $reservationId,
            1,
            true
        );

        $mailSent = false;
        if ($sendEmail) {
            $rec = self::resolveReservationRecipient($res);
            if ($rec['email'] !== '' && Validate::isEmail($rec['email'])) {
                $ml = self::resolveMailLang($rec['id_lang'], 'deposit_returned');
                $isFr = ($ml['iso'] === 'fr');
                $cfg = self::getGlobalConfig();
                $shopName = (string) (Configuration::get('PS_SHOP_NAME', null, null, $rec['id_shop']) ?: 'Notre gîte');
                $shopUrl = Tools::getShopDomainSsl(true) . __PS_BASE_URI__;
                $contactEmail = $cfg['contact_email'] ?: (string) Configuration::get('PS_SHOP_EMAIL', null, null, $rec['id_shop']);
                $contactPhone = trim((string) $cfg['contact_phone']);
                $depAmountFmt = number_format((float) $res['deposit_amount'], 2, ',', ' ') . ' €';
                $depRef = trim((string) (isset($res['deposit_reference']) ? $res['deposit_reference'] : ''));

                $subject = $isFr
                    ? ('Caution restituée (' . $depAmountFmt . ') — ' . (string) $res['lodging_name'])
                    : ('Security deposit released (' . $depAmountFmt . ') — ' . (string) $res['lodging_name']);

                $vars = array(
                    '{guest_name}' => $rec['name'] ?: ($isFr ? 'Client' : 'Guest'),
                    '{lodging_name}' => (string) ($res['lodging_name'] ?: $shopName),
                    '{check_in}' => self::formatDateFr((string) $res['check_in']),
                    '{check_out}' => self::formatDateFr((string) $res['check_out']),
                    '{deposit_amount}' => $depAmountFmt,
                    '{deposit_mode_label}' => self::getDepositModeLabel((string) $res['deposit_mode'], $isFr),
                    '{deposit_ref_label}' => $depRef !== '' ? (' — réf. ' . $depRef) : '',
                    '{contact_email}' => $contactEmail,
                    '{contact_phone_html}' => $contactPhone !== '' ? (' ou au <strong>' . htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8') . '</strong>') : '',
                    '{contact_phone_txt}' => $contactPhone !== '' ? (' / ' . $contactPhone) : '',
                    '{accent_color}' => $cfg['accent_color'],
                    '{shop_name}' => $shopName,
                    '{shop_url}' => $shopUrl,
                );

                try {
                    $mailSent = (bool) Mail::Send(
                        $ml['id_lang'],
                        'deposit_returned',
                        $subject,
                        $vars,
                        $rec['email'],
                        $rec['name'] ?: null,
                        null,
                        null,
                        null,
                        null,
                        $ml['dir'],
                        false,
                        $rec['id_shop']
                    );
                } catch (Throwable $e) {
                    $mailSent = false;
                }
            }
        }

        return array('ok' => true, 'mail_sent' => $mailSent);
    }

    /**
     * Mark security deposit as partially or fully retained with amount & reason.
     *
     * @param int    $reservationId
     * @param float  $retainedAmount
     * @param string $reason
     * @return array
     */
    public static function markDepositRetained($reservationId, $retainedAmount, $reason = '')
    {
        $res = self::getReservationById((int) $reservationId);
        if ($res === null) {
            return array('ok' => false, 'error' => 'Réservation introuvable.');
        }

        $maxDep = round((float) $res['deposit_amount'], 2);
        $ret = round(max(0.01, (float) $retainedAmount), 2);
        if ($maxDep > 0 && $ret > $maxDep) {
            $ret = $maxDep;
        }

        $now = date('Y-m-d H:i:s');
        Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'deposit_status' => pSQL(self::DEPOSIT_STATUS_RETAINED),
                'deposit_retained_amount' => $ret,
                'deposit_notes' => pSQL(trim((string) $reason)),
                'deposit_updated_at' => pSQL($now),
                'date_upd' => pSQL($now),
            ),
            '`id_reservation` = ' . (int) $reservationId,
            1,
            true
        );

        return array('ok' => true, 'retained_amount' => $ret);
    }

    /**
     * CRON helper: automatically send deposit requests for confirmed bookings arriving within X days.
     *
     * @return int Number of deposit request emails sent
     */
    public static function sendDueDepositRequests()
    {
        $cfg = self::getGlobalConfig();
        $days = (int) $cfg['deposit_auto_request_days'];
        if ($days <= 0) {
            return 0;
        }

        $rows = Db::getInstance()->executeS(
            'SELECT `id_reservation`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation`
             WHERE `status` = "' . pSQL(self::STATUS_CONFIRMED) . '"
               AND `deposit_status` = "' . pSQL(self::DEPOSIT_STATUS_PENDING) . '"
               AND `deposit_amount` > 0
               AND `deposit_requested_at` IS NULL
               AND `check_in` >= CURDATE()
               AND `check_in` <= DATE_ADD(CURDATE(), INTERVAL ' . (int) $days . ' DAY)
             ORDER BY `check_in` ASC
             LIMIT 30',
            true,
            false
        );

        $sent = 0;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $r = self::sendDepositRequest((int) $row['id_reservation']);
                if (!empty($r['ok'])) {
                    $sent++;
                }
            }
        }
        return $sent;
    }

    /**
     * Human label for extra pricing type.
     *
     * @param string $type
     * @return string
     */
    public static function getPricingTypeLabel($type)
    {
        switch ($type) {
            case 'per_night':
                return '/ nuit';
            case 'per_person':
                return '/ personne';
            case 'per_person_night':
                return '/ pers. / nuit';
            case 'per_stay':
            default:
                return '/ séjour';
        }
    }
}
