<?php
class ControllerExtensionModuleFilecheck extends Controller {

    // ── Event: inject Filecheck script config on product pages ────────────────

    public function eventInjectFooter(&$route, &$args, &$output) {
        $current_route = $this->request->get['route'] ?? '';
        if ($current_route !== 'product/product') return;

        $product_id = (int)($this->request->get['product_id'] ?? 0);
        if (!$product_id) return;

        $this->load->model('setting/setting');
        $s       = $this->model_setting_setting->getSetting('module_filecheck');
        $pk      = $s['module_filecheck_publishable_key']    ?? '';
        $sk      = $s['module_filecheck_secret_key']         ?? '';
        $agent   = $s['module_filecheck_agent_id']           ?? '';
        $api_url = $s['module_filecheck_api_url']            ?? 'https://api.filecheck.io';
        $def_wf  = $s['module_filecheck_default_workflow_id']?? '';
        $status  = $s['module_filecheck_status']             ?? '';

        if ($status !== '1' || empty($pk)) return;

        // Get per-product settings
        require_once DIR_SYSTEM . 'library/filecheck_api.php';
        $q = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "filecheck_product`
             WHERE `product_id` = '" . $product_id . "'"
        );
        $product_settings = $q->num_rows ? $q->row : ['workflow_id' => 'none', 'connector_id' => ''];

        $workflow_id  = $product_settings['workflow_id'];
        $connector_id = $product_settings['connector_id'];

        if ($workflow_id === 'none') return;
        if ($workflow_id === 'global') {
            $workflow_id = $def_wf;
        }
        if (empty($workflow_id)) return;

        $nonce       = md5(session_id() . 'fc_save_job');
        $save_job_url = $this->url->link('extension/module/filecheck/saveJob');

        $config = [
            'productId'     => $product_id,
            'publishableKey'=> $pk,
            'workflowId'    => $workflow_id,
            'agentId'       => $agent ?: null,
            'saveJobUrl'    => $save_job_url,
            'nonce'         => $nonce,
        ];
        if ($connector_id) $config['connectorId'] = $connector_id;
        // Artwork after checkout: 'either' makes the upload optional,
        // 'after_order' shows a notice instead of the upload box. Always sent,
        // 'checkout' too, so the account default in the element bundle can
        // never make the product page and the order sync disagree.
        $timing = $this->artworkTiming(isset($product_settings['artwork_timing']) ? $product_settings['artwork_timing'] : '', $s);
        $config['artworkTiming'] = $timing;

        $inject  = '<script>window.FILECHECK_OC_CONFIG = ' . json_encode($config) . ';</script>' . "\n";
        $inject .= '<script async src="https://cdn.filecheck.io/element/' . rawurlencode($pk) . '/filecheck.js"></script>' . "\n";
        $inject .= '<script src="catalog/view/javascript/filecheck/frontend.js"></script>' . "\n";

        $output = str_replace('</body>', $inject . '</body>', $output);
    }

    // ── Event: capture jobId and sync order when order is placed ──────────────

    public function eventOrderAdd(&$route, &$args, &$output) {
        $order_id = (int)$output;
        if (!$order_id) return;

        $order_data = isset($args[0]) ? $args[0] : [];
        $this->saveOrderJobs($order_id, $order_data);
    }

    public function eventOrderEdit(&$route, &$args, &$output) {
        $order_id = (int)($args[0] ?? 0);
        if (!$order_id) return;

        $order_data = isset($args[1]) ? $args[1] : [];
        $this->saveOrderJobs($order_id, $order_data);
    }

    private function saveOrderJobs($order_id, $order_data) {
        $jobs = isset($this->session->data['filecheck_jobs']) ? (array)$this->session->data['filecheck_jobs'] : [];

        $this->load->model('setting/setting');
        $s = $this->model_setting_setting->getSetting('module_filecheck');

        $products = isset($order_data['products']) ? $order_data['products'] : [];
        $line_items = [];

        foreach ($products as $product) {
            $product_id = (int)($product['product_id'] ?? 0);
            if (!$product_id) continue;

            // Artwork after checkout: a line bought without a file, on a
            // product that collects artwork after the order, goes to Filecheck
            // too, so the customer can upload it on the Filecheck upload page.
            if (empty($jobs[$product_id])) {
                $await = $this->awaitWorkflow($product_id, $s);
                if (!$await) continue;
                $line_items[] = [
                    'productId'    => (string)$product_id,
                    'name'         => $product['name'] ?? '',
                    'quantity'     => (int)($product['quantity'] ?? 1),
                    'total'        => (float)($product['total'] ?? 0),
                    'jobId'        => null,
                    'awaitArtwork' => true,
                    'workflowId'   => $await,
                ];
                continue;
            }

            $line_items[] = [
                'productId' => (string)$product_id,
                'name'      => $product['name'] ?? '',
                'quantity'  => (int)($product['quantity'] ?? 1),
                'total'     => (float)($product['total'] ?? 0),
                'jobId'     => $jobs[$product_id],
            ];

            $existing = $this->db->query(
                "SELECT `id` FROM `" . DB_PREFIX . "filecheck_order_job`
                 WHERE `order_id` = '" . (int)$order_id . "'
                   AND `product_id` = '" . (int)$product_id . "'
                   AND `job_id` = '" . $this->db->escape($jobs[$product_id]) . "'
                 LIMIT 1"
            );

            if ($existing->num_rows) continue;

            $this->db->query("
                INSERT INTO `" . DB_PREFIX . "filecheck_order_job`
                    (`order_id`, `product_id`, `job_id`)
                VALUES
                    ('" . (int)$order_id . "',
                     '" . (int)$product_id . "',
                     '" . $this->db->escape($jobs[$product_id]) . "')
            ");
        }

        if (empty($line_items)) return;

        // Sync order details to Filecheck API
        $sk      = $s['module_filecheck_secret_key'] ?? '';
        $api_url = $s['module_filecheck_api_url']    ?? 'https://api.filecheck.io';
        if (!empty($sk)) {
            require_once DIR_SYSTEM . 'library/filecheck_api.php';
            $api = new FilecheckApi($api_url, $sk);

            $api->syncOrder($order_id, [
                'orderId'  => (string)$order_id,
                'orderName' => (string)$order_id,
                'status'   => 'pending',
                'currency' => $order_data['currency_code'] ?? '',
                'total'    => (float)($order_data['total'] ?? 0),
                'customer' => [
                    'id'    => isset($order_data['customer_id']) ? (string)$order_data['customer_id'] : null,
                    'name'  => trim(($order_data['firstname'] ?? '') . ' ' . ($order_data['lastname'] ?? '')),
                    'email' => $order_data['email'] ?? '',
                ],
                'items' => $line_items,
            ]);
        }

        // Clear session jobs
        unset($this->session->data['filecheck_jobs']);
    }

    // ── Artwork after checkout ────────────────────────────────────────────────

    private function artworkTiming($product_timing, $s) {
        $valid  = ['checkout', 'either', 'after_order'];
        $timing = in_array($product_timing, $valid, true) ? $product_timing : (isset($s['module_filecheck_artwork_timing']) ? $s['module_filecheck_artwork_timing'] : '');
        return in_array($timing, $valid, true) ? $timing : 'checkout';
    }

    /** Workflow id when this product collects artwork after the order, else ''. */
    private function awaitWorkflow($product_id, $s) {
        $q = $this->db->query("SELECT * FROM `" . DB_PREFIX . "filecheck_product` WHERE `product_id` = '" . (int)$product_id . "'");
        if (!$q->num_rows) return '';
        $workflow_id = $q->row['workflow_id'];
        if ($workflow_id === 'global') $workflow_id = isset($s['module_filecheck_default_workflow_id']) ? $s['module_filecheck_default_workflow_id'] : '';
        if (empty($workflow_id) || $workflow_id === 'none') return '';
        return $this->artworkTiming(isset($q->row['artwork_timing']) ? $q->row['artwork_timing'] : '', $s) === 'checkout' ? '' : $workflow_id;
    }

    private function orderMayAwaitArtwork($order_id, $s) {
        $q = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$order_id . "'");
        foreach ($q->rows as $row) {
            if ($this->awaitWorkflow((int)$row['product_id'], $s)) return true;
        }
        return false;
    }

    /** { url, status, ... } for an order still waiting for artwork, else null. */
    private function uploadLink($order_id) {
        $this->load->model('setting/setting');
        $s  = $this->model_setting_setting->getSetting('module_filecheck');
        $sk = isset($s['module_filecheck_secret_key']) ? $s['module_filecheck_secret_key'] : '';
        if (empty($sk) || !$this->orderMayAwaitArtwork($order_id, $s)) return null;

        require_once DIR_SYSTEM . 'library/filecheck_api.php';
        $api  = new FilecheckApi(isset($s['module_filecheck_api_url']) ? $s['module_filecheck_api_url'] : 'https://api.filecheck.io', $sk);
        $link = $api->getUploadLink($order_id);
        return ($link && (isset($link['status']) ? $link['status'] : '') !== 'complete') ? $link : null;
    }

    // Order confirmed (status set for the first time): email the upload link
    // once, through the store's own mail settings.
    public function eventOrderHistory(&$route, &$args, &$output) {
        $order_id        = isset($args[0]) ? (int)$args[0] : 0;
        $order_status_id = isset($args[1]) ? (int)$args[1] : 0;
        if (!$order_id || !$order_status_id) return;

        $this->load->model('setting/setting');
        $s = $this->model_setting_setting->getSetting('module_filecheck');
        if ((isset($s['module_filecheck_upload_email']) ? $s['module_filecheck_upload_email'] : '1') !== '1') return;
        // No mail engine set up yet: leave the order unmarked, so the link is
        // still emailed on a later status change once mail works.
        if (!$this->config->get('config_mail_engine')) return;

        $sent = $this->db->query("SELECT `order_id` FROM `" . DB_PREFIX . "filecheck_order_upload` WHERE `order_id` = '" . $order_id . "'");
        if ($sent->num_rows) return;

        $link = $this->uploadLink($order_id);
        if (!$link) return;

        $this->load->model('checkout/order');
        $order = $this->model_checkout_order->getOrder($order_id);
        if (!$order || !filter_var(isset($order['email']) ? $order['email'] : '', FILTER_VALIDATE_EMAIL)) return;

        $store   =html_entity_decode((string)($order['store_name'] ? $order['store_name'] : $this->config->get('config_name')), ENT_QUOTES, 'UTF-8');
        $url     = $link['url'];
        $subject = sprintf('Upload your artwork for order #%s', $order_id);
        $intro   = sprintf('Thanks for your order #%s. We need your artwork for some items on this order before we can print them.', $order_id);
        $html    = '<p>' . htmlspecialchars('Hi ' . trim($order['firstname'] . ' ' . $order['lastname']) . ',', ENT_QUOTES, 'UTF-8') . '</p>'
                 . '<p>' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p>'
                 . '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="font-weight:bold;">Upload artwork</a></p>'
                 . '<p>We will check your files and show you a proof to approve.</p>'
                 . '<p>' . htmlspecialchars($store, ENT_QUOTES, 'UTF-8') . '</p>';
        $text    = $intro . "\n\nUpload your files any time at:\n" . $url . "\n\nWe will check them and show you a proof to approve.\n\n" . $store;

        try {
            $mail = new Mail($this->config->get('config_mail_engine'));
            $mail->parameter     = $this->config->get('config_mail_parameter');
            $mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
            $mail->smtp_username = $this->config->get('config_mail_smtp_username');
            $mail->smtp_password = html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
            $mail->smtp_port     = $this->config->get('config_mail_smtp_port');
            $mail->smtp_timeout  = $this->config->get('config_mail_smtp_timeout');
            $mail->setTo($order['email']);
            $mail->setFrom($this->config->get('config_email'));
            $mail->setSender($store);
            $mail->setSubject($subject);
            $mail->setHtml($html);
            $mail->setText($text);
            $mail->send();
            // Only once it went out: a failed send is tried again on the next
            // status change.
            $this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "filecheck_order_upload` (`order_id`) VALUES ('" . $order_id . "')");
        } catch (\Exception $e) {
            $this->log->write('Filecheck upload link email failed: ' . $e->getMessage());
        }
    }

    // The customer's order page: an "Upload artwork" box while the order waits.
    public function eventAccountOrderInfo(&$route, &$args, &$output) {
        $order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
        if (!$order_id) return;
        $link = $this->uploadLink($order_id);
        if (!$link) return;

        $box = '<div class="alert alert-info">Some items on this order still need your artwork. '
             . '<a class="btn btn-primary btn-sm" style="margin-left:8px;" href="' . htmlspecialchars($link['url'], ENT_QUOTES, 'UTF-8') . '">Upload artwork</a></div>';
        $count = 0;
        $output = preg_replace('/(<div id="content"[^>]*>)/', '$1' . $box, $output, 1, $count);
        if (!$count) $output = $box . $output;
    }

    // ── AJAX: save jobId to session (called by frontend JS) ───────────────────

    public function saveJob() {
        $json = [];

        $nonce      = $this->request->post['nonce']      ?? '';
        $product_id = (int)($this->request->post['product_id'] ?? 0);
        $job_id     = $this->request->post['job_id']     ?? '';

        // Verify nonce
        if ($nonce !== md5(session_id() . 'fc_save_job')) {
            $json['error'] = 'Invalid nonce.';
            $this->response->addHeader('Content-Type: application/json');
            $this->response->setOutput(json_encode($json));
            return;
        }

        if (!$product_id) {
            $json['error'] = 'Invalid product ID.';
        } else {
            if (!isset($this->session->data['filecheck_jobs'])) {
                $this->session->data['filecheck_jobs'] = [];
            }
            if ($job_id) {
                $this->session->data['filecheck_jobs'][$product_id] = preg_replace('/[^a-zA-Z0-9_\-]/', '', $job_id);
            }
            $json['success'] = true;
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
