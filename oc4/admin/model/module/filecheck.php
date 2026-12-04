<?php
namespace Opencart\Admin\Model\Extension\Filecheck\Module;

class Filecheck extends \Opencart\System\Engine\Model {

    public function install(): void {
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "filecheck_product` (
                `product_id`   INT(11)     NOT NULL,
                `workflow_id`  VARCHAR(64) NOT NULL DEFAULT '',
                `connector_id` VARCHAR(64) NOT NULL DEFAULT '',
                PRIMARY KEY (`product_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $this->db->query("
            CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "filecheck_order_job` (
                `id`          INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_id`    INT(11)          NOT NULL,
                `product_id`  INT(11)          NOT NULL,
                `job_id`      VARCHAR(128)     NOT NULL DEFAULT '',
                `downloaded`  TINYINT(1)       NOT NULL DEFAULT 0,
                `created_at`  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_order_id` (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Artwork after checkout (1.1.0): per-product timing, and which orders
        // were already sent the upload link email.
        $col = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "filecheck_product` LIKE 'artwork_timing'");
        if (!$col->num_rows) {
            $this->db->query("ALTER TABLE `" . DB_PREFIX . "filecheck_product` ADD `artwork_timing` VARCHAR(16) NOT NULL DEFAULT ''");
        }
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "filecheck_order_upload` (
                `order_id`  INT(11)  NOT NULL,
                `mailed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    public function uninstall(): void {
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "filecheck_product`");
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "filecheck_order_job`");
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "filecheck_order_upload`");
    }

    public function getProductSettings(int $product_id): array {
        $q = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "filecheck_product`
             WHERE `product_id` = '" . $product_id . "'"
        );
        $row = $q->num_rows ? $q->row : ['workflow_id' => 'none', 'connector_id' => ''];
        $row['artwork_timing'] = $row['artwork_timing'] ?? '';
        return $row;
    }

    public function saveProductSettings(int $product_id, string $workflow_id, string $connector_id, string $artwork_timing = ''): void {
        $timing = in_array($artwork_timing, ['checkout', 'either', 'after_order'], true) ? $artwork_timing : '';
        $this->db->query("
            INSERT INTO `" . DB_PREFIX . "filecheck_product`
                (`product_id`, `workflow_id`, `connector_id`, `artwork_timing`)
            VALUES
                ('" . $product_id . "',
                 '" . $this->db->escape($workflow_id) . "',
                 '" . $this->db->escape($connector_id) . "',
                 '" . $this->db->escape($timing) . "')
            ON DUPLICATE KEY UPDATE
                `workflow_id`    = '" . $this->db->escape($workflow_id) . "',
                `connector_id`   = '" . $this->db->escape($connector_id) . "',
                `artwork_timing` = '" . $this->db->escape($timing) . "'
        ");
    }

    public function getOrderJobs(int $order_id): array {
        $q = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "filecheck_order_job`
             WHERE `order_id` = '" . $order_id . "'"
        );
        return $q->rows;
    }

    public function isOrderProcessed(int $order_id): bool {
        $q = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "filecheck_order_job`
             WHERE `order_id` = '" . $order_id . "' AND `downloaded` = 1"
        );
        return (int)$q->row['cnt'] > 0;
    }

    public function markOrderDownloaded(int $order_id): void {
        $this->db->query(
            "UPDATE `" . DB_PREFIX . "filecheck_order_job`
             SET `downloaded` = 1
             WHERE `order_id` = '" . $order_id . "'"
        );
    }
}
