<?php
/**
 * PayzCore - Catalog Model
 *
 * Handles payment method availability and database operations
 * for the PayzCore extension on the storefront.
 *
 * @package    PayzCore OpenCart Extension
 * @version    1.0.2
 */
class ModelExtensionPaymentPayzcore extends Model {
    /**
     * Check if the payment method is available for the current order.
     *
     * Called by OpenCart during checkout to determine which payment
     * methods to display. Checks geo zone restrictions and status.
     *
     * @param array $address Customer billing/payment address.
     * @param float $total   Order total.
     *
     * @return array|void Payment method info array, or nothing if unavailable.
     */
    public function getMethod($address, $total) {
        $this->load->language('extension/payment/payzcore');

        // Check if minimum total requirement is met (must be > 0)
        if ($total <= 0) {
            return;
        }

        // Hide the method when the store has no USD exchange rate
        if ($this->getUsdAmount($total) === null) {
            return;
        }

        // Geo zone check
        $geo_zone_id = (int)$this->config->get('payment_payzcore_geo_zone_id');

        if ($geo_zone_id) {
            $query = $this->db->query(
                "SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone`
                 WHERE `geo_zone_id` = '" . (int)$geo_zone_id . "'
                 AND `country_id` = '" . (int)$address['country_id'] . "'
                 AND (`zone_id` = '" . (int)$address['zone_id'] . "' OR `zone_id` = '0')"
            );

            if (!$query->num_rows) {
                return;
            }
        }

        // Build network and token display
        $enabled_networks = $this->getEnabledNetworks();
        $token = $this->getDefaultToken();

        $network_labels = array(
            'TRC20'    => 'TRC20 (Tron)',
            'BEP20'    => 'BEP20 (BSC)',
            'ERC20'    => 'ERC20 (Ethereum)',
            'POLYGON'  => 'Polygon',
            'ARBITRUM' => 'Arbitrum',
        );

        if (count($enabled_networks) === 1) {
            $network = $enabled_networks[0];
            $network_label = isset($network_labels[$network]) ? $network_labels[$network] : $network;

            if ($network === 'TRC20') { $token = 'USDT'; }

            $title = str_replace('USDT', $token, $this->language->get('text_title'));
            $title .= ' - ' . $network_label;
        } else {
            $title = $this->language->get('text_title_multi') . ' - Multiple networks';
        }

        return array(
            'code'       => 'payzcore',
            'title'      => $title,
            'terms'      => '',
            'sort_order' => (int)$this->config->get('payment_payzcore_sort_order'),
        );
    }

    /**
     * Convert an order total from the store's base currency to USD.
     *
     * OpenCart keeps every price in the base currency and multiplies it with
     * the currency's value (Cart\Currency::format()). The same rule is used
     * here, so the result equals the total shown in USD. Currency::convert()
     * is not used: it silently assumes rate 1 for a missing currency.
     *
     * @param float|string $total Total in the store's base currency.
     *
     * @return float|null USD amount with 2 decimals, or null without a usable USD rate.
     */
    public function getUsdAmount($total) {
        $rate = (float)$this->currency->getValue('USD');
        $amount = round((float)$total * $rate, 2);

        return $rate > 0 && $amount > 0 ? $amount : null;
    }

    /**
     * Get the list of enabled blockchain networks from cached API config.
     *
     * Networks are fetched from the PayzCore API when admin saves settings
     * and stored in payment_payzcore_cached_config. Falls back to TRC20
     * if no cached config is available.
     *
     * @return array List of network codes (e.g. ['TRC20', 'BEP20']).
     */
    public function getEnabledNetworks() {
        $cached_json = $this->config->get('payment_payzcore_cached_config');

        if (!empty($cached_json)) {
            $cached = json_decode($cached_json, true);
            if (is_array($cached) && !empty($cached['networks'])) {
                $networks = array();
                foreach ($cached['networks'] as $c) {
                    if (isset($c['network'])) {
                        $networks[] = $c['network'];
                    }
                }
                if (!empty($networks)) {
                    return $networks;
                }
            }
        }

        // No cached config available - default to TRC20
        return array('TRC20');
    }

    /**
     * Get the default token from cached API config.
     *
     * @return string Token identifier (USDT or USDC).
     */
    public function getDefaultToken() {
        $cached_json = $this->config->get('payment_payzcore_cached_config');

        if (!empty($cached_json)) {
            $cached = json_decode($cached_json, true);
            if (is_array($cached) && !empty($cached['default_token'])) {
                return $cached['default_token'];
            }
        }

        return 'USDT';
    }

    /**
     * Store a payment monitoring record linked to an order.
     *
     * @param int   $order_id     OpenCart order ID.
     * @param array $payment_data Payment data from PayzCore API response:
     *   - payment_id (string): PayzCore payment UUID.
     *   - address (string):    Blockchain address for receiving USDT.
     *   - amount (string):     Expected amount with random cents.
     *   - network (string):    TRC20, BEP20, ERC20, POLYGON, or ARBITRUM.
     *   - token (string):     USDT or USDC.
     *   - status (string):     Payment status.
     *   - qr_code (string):    Base64-encoded QR code image.
     *   - expires_at (string): ISO 8601 expiry timestamp.
     *
     * @return void
     */
    public function addPayment($order_id, $payment_data) {
        $this->db->query(
            "INSERT INTO `" . DB_PREFIX . "payzcore_payments` SET
            `order_id` = '" . (int)$order_id . "',
            `payment_id` = '" . $this->db->escape($payment_data['payment_id']) . "',
            `address` = '" . $this->db->escape($payment_data['address']) . "',
            `amount` = '" . (float)$payment_data['amount'] . "',
            `network` = '" . $this->db->escape($payment_data['network']) . "',
            `token` = '" . $this->db->escape(isset($payment_data['token']) ? $payment_data['token'] : 'USDT') . "',
            `status` = '" . $this->db->escape($payment_data['status']) . "',
            `qr_code` = '" . $this->db->escape(isset($payment_data['qr_code']) ? $payment_data['qr_code'] : '') . "',
            `notice` = " . (isset($payment_data['notice']) ? "'" . $this->db->escape($payment_data['notice']) . "'" : "NULL") . ",
            `requires_txid` = '" . (isset($payment_data['requires_txid']) ? (int)$payment_data['requires_txid'] : 0) . "',
            `confirm_endpoint` = '" . $this->db->escape(isset($payment_data['confirm_endpoint']) ? $payment_data['confirm_endpoint'] : '') . "',
            `expires_at` = " . (isset($payment_data['expires_at']) ? "'" . $this->db->escape($payment_data['expires_at']) . "'" : "NULL") . ",
            `created_at` = NOW()"
        );
    }

    /**
     * Get the payment record for an order.
     *
     * @param int $order_id OpenCart order ID.
     *
     * @return array|false Payment record or false if not found.
     */
    public function getPaymentByOrderId($order_id) {
        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "payzcore_payments`
             WHERE `order_id` = '" . (int)$order_id . "'
             ORDER BY `id` DESC
             LIMIT 1"
        );

        return $query->num_rows ? $query->row : false;
    }

    /**
     * Get the payment record by PayzCore payment ID.
     *
     * @param string $payment_id PayzCore payment UUID.
     *
     * @return array|false Payment record or false if not found.
     */
    public function getPaymentByPaymentId($payment_id) {
        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "payzcore_payments`
             WHERE `payment_id` = '" . $this->db->escape($payment_id) . "'
             LIMIT 1"
        );

        return $query->num_rows ? $query->row : false;
    }

    /**
     * Get the payment record by external order ID prefix.
     *
     * External order IDs are stored as "oc-{order_id}" in PayzCore.
     *
     * @param string $external_order_id External order ID string.
     *
     * @return array|false Payment record or false if not found.
     */
    public function getPaymentByExternalOrderId($external_order_id) {
        // Extract order_id from "oc-123" or "oc-123-r0a1b2c3d" (retry attempt) format
        if (!preg_match('/^oc-(\d+)(?:-r[0-9a-f]{8})?$/', (string)$external_order_id, $m)) {
            return false;
        }
        $order_id = (int)$m[1];

        if ($order_id <= 0) {
            return false;
        }

        return $this->getPaymentByOrderId($order_id);
    }

    /**
     * Whether any payment of this order was applied as paid by a webhook.
     *
     * @param int $order_id OpenCart order ID.
     *
     * @return bool
     */
    public function hasPaidPayment($order_id) {
        $query = $this->db->query(
            "SELECT `id` FROM `" . DB_PREFIX . "payzcore_payments`
             WHERE `order_id` = '" . (int)$order_id . "'
             AND `status` = 'paid'
             LIMIT 1"
        );

        return (bool)$query->num_rows;
    }

    /**
     * Update the status of one payment and optionally its transaction hash.
     *
     * A paid payment is final and is never changed.
     *
     * @param string $payment_id PayzCore payment UUID.
     * @param string $status     New status value.
     * @param string $tx_hash    Transaction hash (optional).
     *
     * @return void
     */
    public function updatePaymentStatus($payment_id, $status, $tx_hash = '') {
        $sql = "UPDATE `" . DB_PREFIX . "payzcore_payments` SET
                `status` = '" . $this->db->escape($status) . "'";

        if (!empty($tx_hash)) {
            $sql .= ", `tx_hash` = '" . $this->db->escape($tx_hash) . "'";
        }

        $sql .= " WHERE `payment_id` = '" . $this->db->escape($payment_id) . "' AND `status` <> 'paid'";

        $this->db->query($sql);
    }

    /**
     * Record a payment as paid. A payment that is not stored locally yet (its
     * insert failed at checkout) is added, so a repeated webhook is recognised.
     *
     * @param int         $order_id   OpenCart order ID.
     * @param string      $payment_id PayzCore payment UUID.
     * @param array|false $record     Local record of this payment, if any.
     * @param array       $payload    Verified webhook payload.
     *
     * @return void
     */
    public function markPaid($order_id, $payment_id, $record, $payload) {
        if (!$record) {
            $this->addPayment($order_id, array(
                'payment_id' => $payment_id,
                'address'    => isset($payload['address']) ? $payload['address'] : '',
                'amount'     => isset($payload['expected_amount']) ? $payload['expected_amount'] : 0,
                'network'    => isset($payload['network']) ? $payload['network'] : '',
                'token'      => isset($payload['token']) ? $payload['token'] : 'USDT',
                'status'     => 'pending',
            ));
        }

        $this->updatePaymentStatus($payment_id, 'paid', isset($payload['tx_hash']) ? $payload['tx_hash'] : '');
    }

    /**
     * Take the per-order webhook lock (MySQL advisory lock, released on disconnect).
     *
     * @param int $order_id OpenCart order ID.
     *
     * @return bool True if the lock was taken.
     */
    public function lockOrder($order_id) {
        $query = $this->db->query("SELECT GET_LOCK('" . $this->lockName($order_id) . "', 10) AS `locked`");

        return !empty($query->row['locked']);
    }

    /**
     * Release the per-order webhook lock.
     *
     * @param int $order_id OpenCart order ID.
     *
     * @return void
     */
    public function unlockOrder($order_id) {
        $this->db->query("SELECT RELEASE_LOCK('" . $this->lockName($order_id) . "')");
    }

    /**
     * Lock names are shared by the whole MySQL server, so include the database.
     *
     * @param int $order_id OpenCart order ID.
     *
     * @return string Hex-only name, safe inside SQL.
     */
    private function lockName($order_id) {
        return 'payzcore_' . md5(DB_DATABASE . DB_PREFIX . (int)$order_id);
    }
}
