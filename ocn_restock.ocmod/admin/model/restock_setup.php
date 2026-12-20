<?php
namespace Opencart\Admin\Model\Extension\OcnRestock;

class RestockSetup extends \Opencart\System\Engine\Model {
	private const CODE = 'ocn_restock';
	private const ACTION = 'extension/ocn_restock/cron/restock';
	private const EVENTS = [
		'ocn_restock_form' => ['catalog/view/product/product/before', 'form'],
		'ocn_restock_inject' => ['catalog/view/product/product/after', 'inject'],
		'ocn_restock_confirm' => ['catalog/controller/extension/ocn_theme_ai_simple/product/restock.confirm/before', 'legacy'],
		'ocn_restock_cancel' => ['catalog/controller/extension/ocn_theme_ai_simple/product/restock.unsubscribe/before', 'legacy']
	];

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ocn_restock (
			restock_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			store_id INT UNSIGNED NOT NULL,
			product_id INT UNSIGNED NOT NULL,
			language VARCHAR(32) NOT NULL,
			email VARCHAR(254) NOT NULL,
			options TEXT NOT NULL,
			request_key CHAR(64) CHARACTER SET ascii NULL,
			token_hash CHAR(64) CHARACTER SET ascii NOT NULL,
			ip_hash CHAR(64) CHARACTER SET ascii NOT NULL,
			status VARCHAR(16) NOT NULL,
			date_added DATETIME NOT NULL,
			date_modified DATETIME NOT NULL,
			PRIMARY KEY (restock_id),
			UNIQUE KEY subscription (request_key),
			UNIQUE KEY token (token_hash),
			KEY queue (store_id, status, date_modified, restock_id),
			KEY ip_date (ip_hash, date_added),
			KEY email_date (email(150), date_added),
			KEY expiry (status, date_added)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->migrate();
		$this->cron();
		$this->load->model('setting/event');
		foreach (self::EVENTS as $code => [$trigger, $method]) {
			if (!$this->model_setting_event->getEventByCode($code)) {
				$this->model_setting_event->addEvent([
					'code'        => $code,
					'description' => 'OCN: Restock notifications (' . $method . ')',
					'trigger'     => $trigger,
					'action'      => 'extension/ocn_restock/event/restock.' . $method,
					'status'      => 1,
					'sort_order'  => 990
				]);
			}
		}
	}

	/** Keep the first scheduled job and its enabled flag, including a paused legacy job. */
	private function cron(): void {
		$jobs = $this->db->query("SELECT cron_id, action FROM `" . DB_PREFIX . "cron` WHERE code = 'ocn_restock' ORDER BY cron_id")->rows;
		$this->load->model('setting/cron');
		$job = array_shift($jobs);
		if (!$job) {
			$this->model_setting_cron->addCron(self::CODE, $this->language->get('text_restock_cron'), 'hour', self::ACTION, true);
		} elseif ($job['action'] !== self::ACTION) {
			$this->db->query("UPDATE `" . DB_PREFIX . "cron` SET `action` = '" . self::ACTION . "', `description` = '" . $this->db->escape($this->language->get('text_restock_cron')) . "', `cycle` = 'hour' WHERE cron_id = " . (int)$job['cron_id']);
		}
		foreach ($jobs as $duplicate) {
			$this->model_setting_cron->deleteCron((int)$duplicate['cron_id']);
		}
	}

	public function stores(): array {
		$this->load->model('setting/store');
		$stores = [0 => (string)$this->config->get('config_name')];
		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[(int)$store['store_id']] = $store['name'];
		}
		return $stores;
	}

	/** Initial import only. Reinstalling after OpenCart removed module_restock must not restart mail. */
	private function migrate(): void {
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting;
		$import = !$settings->getValue('ocn_restock_migration_done', 0);
		$legacy = [];
		$present = [];
		$rows = $this->db->query("SELECT store_id, `key`, `value` FROM `" . DB_PREFIX . "setting`
			WHERE `key` IN ('theme_ai_simple_restock_status', 'module_restock_status')")->rows;
		foreach ($rows as $row) {
			if ($row['key'] === 'module_restock_status') {
				$present[(int)$row['store_id']] = true;
			} else {
				$legacy[(int)$row['store_id']] = $row['value'];
			}
		}

		$stores = $this->stores();
		$missing = array_diff_key($stores, $present);
		if (!$import && !$missing) {
			return;
		}

		$this->db->query('START TRANSACTION');
		try {
			foreach ($missing as $id => $name) {
				$enabled = $import && ($legacy[$id] ?? $legacy[0] ?? '0') === '1';
				$settings->editSetting('module_restock', ['module_restock_status' => $enabled ? '1' : '0'], $id);
			}
			if ($import) {
				// Disable the old form only after every store has its independent status.
				$this->db->query("UPDATE `" . DB_PREFIX . "setting` SET `value` = '0' WHERE `key` = 'theme_ai_simple_restock_status'
					AND store_id IN (" . implode(',', array_map('intval', array_keys($stores))) . ")");
				$settings->editSetting('ocn_restock_migration', ['ocn_restock_migration_done' => '1'], 0);
			}
			$this->db->query('COMMIT');
		} catch (\Throwable $error) {
			$this->db->query('ROLLBACK');
			throw $error;
		}
	}

	/** Only aggregate counters enter the admin response. */
	public function totals(): array {
		$rows = $this->db->query("SELECT store_id, status, COUNT(*) AS total FROM `" . DB_PREFIX . "ocn_restock`
			WHERE status IN ('pending', 'active', 'sending') GROUP BY store_id, status")->rows;
		$totals = [];
		foreach ($rows as $row) {
			$totals[(int)$row['store_id']][$row['status']] = (int)$row['total'];
		}
		return $totals;
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys(self::EVENTS) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cron` WHERE code = 'ocn_restock' AND action = '" . self::ACTION . "'");
		// The shared queue and the one-time migration marker survive uninstallation.
	}
}
