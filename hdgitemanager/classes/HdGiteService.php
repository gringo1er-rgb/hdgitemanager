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
    const STATUS_CONFIRMED = 'confirmed';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_BLOCKED = 'blocked';

    /**
     * Global module settings.
     *
     * @return array
     */
    public static function getGlobalConfig()
    {
        return array(
            'display_on_home' => (int) Configuration::get('HDGITE_DISPLAY_ON_HOME'),
            'accent_color' => (string) (Configuration::get('HDGITE_ACCENT_COLOR') ?: '#3B5949'),
            'secondary_color' => (string) (Configuration::get('HDGITE_SECONDARY_COLOR') ?: '#B86B4B'),
            'hold_minutes' => max(5, (int) (Configuration::get('HDGITE_HOLD_MINUTES') ?: 20)),
            'contact_email' => (string) (Configuration::get('HDGITE_CONTACT_EMAIL') ?: Configuration::get('PS_SHOP_EMAIL')),
            'contact_phone' => (string) (Configuration::get('HDGITE_CONTACT_PHONE') ?: ''),
            'ical_token' => (string) Configuration::get('HDGITE_ICAL_TOKEN'),
        );
    }

    /**
     * Purge expired temporary checkout holds (and remove their legacy SpecificPrice if PS < 8.1).
     */
    public static function purgeExpiredHolds()
    {
        $db = Db::getInstance();

        if (self::usesLegacySpecificPrice()) {
            $expired = $db->executeS(
                'SELECT r.`id_cart`, l.`id_product`
                 FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
                 INNER JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
                 WHERE r.`status` = "' . pSQL(self::STATUS_HOLD) . '"
                   AND r.`hold_expires_at` IS NOT NULL
                   AND r.`hold_expires_at` < NOW()'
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
               AND `status` IN ("' . pSQL(self::STATUS_CONFIRMED) . '", "' . pSQL(self::STATUS_BLOCKED) . '", "' . pSQL(self::STATUS_HOLD) . '")
               AND `check_out` > "' . pSQL($fromDate) . '"
               AND `check_in` < "' . pSQL($toDate) . '"' . $excludeSql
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
                    OR (`status` = "' . pSQL(self::STATUS_HOLD) . '" AND (`hold_expires_at` IS NULL OR `hold_expires_at` >= NOW()))
                  )
                  AND `check_in` < "' . pSQL($checkOut) . '"
                  AND `check_out` > "' . pSQL($checkIn) . '"'
                . $excludeSql
                . ' LIMIT 1' . $lockSql;

        return (bool) Db::getInstance()->getValue($sql);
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
            'SELECT r.*, l.`name` AS `lodging_name`, l.`id_product`, l.`checkin_time`, l.`checkout_time`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             WHERE r.`id_cart` = ' . (int) $cartId . '
               AND r.`status` IN ("' . pSQL(self::STATUS_HOLD) . '", "' . pSQL(self::STATUS_CONFIRMED) . '")
             ORDER BY r.`id_reservation` DESC'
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
            'SELECT r.*, l.`name` AS `lodging_name`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             WHERE r.`id_order` = ' . (int) $orderId . '
             ORDER BY r.`id_reservation` DESC'
        );

        if (!is_array($row) || empty($row)) {
            return null;
        }

        $decoded = !empty($row['extras_json']) ? json_decode((string) $row['extras_json'], true) : array();
        $row['extras'] = is_array($decoded) ? $decoded : array();
        return $row;
    }

    /**
     * Confirm reservation on validated PrestaShop order.
     *
     * @param int    $cartId
     * @param int    $orderId
     * @param int    $customerId
     * @param string $guestName
     * @param string $guestEmail
     * @param string $guestPhone
     * @return bool
     */
    public static function confirmOrderReservation($cartId, $orderId, $customerId, $guestName, $guestEmail, $guestPhone = '')
    {
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        return Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'id_order' => (int) $orderId,
                'id_customer' => (int) $customerId,
                'status' => pSQL(self::STATUS_CONFIRMED),
                'hold_expires_at' => null,
                'guest_name' => pSQL($guestName),
                'guest_email' => pSQL($guestEmail),
                'guest_phone' => pSQL($guestPhone),
                'date_upd' => pSQL($now),
            ),
            '`id_cart` = ' . (int) $cartId . ' AND `status` IN ("' . pSQL(self::STATUS_HOLD) . '", "' . pSQL(self::STATUS_CONFIRMED) . '")',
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
                'date_upd' => pSQL($now),
            ),
            '`id_order` = ' . (int) $orderId
        );
    }

    /**
     * Generate RFC 5545 iCal feed (global or filtered to 1 lodging).
     *
     * @param int $lodgingId
     * @return string
     */
    public static function generateIcal($lodgingId = 0)
    {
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
             WHERE r.`status` IN ("' . pSQL(self::STATUS_CONFIRMED) . '", "' . pSQL(self::STATUS_BLOCKED) . '")'
            . $whereLodging . '
             ORDER BY r.`check_in` ASC'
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
                $summary = $prefix . ($row['status'] === self::STATUS_BLOCKED
                    ? 'Bloqué — ' . ($row['notes'] ?: 'Indisponible')
                    : 'Réservé — ' . ($row['guest_name'] ?: ('Commande #' . (int) $row['id_order'])));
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
                $lines[] = 'STATUS:CONFIRMED';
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
