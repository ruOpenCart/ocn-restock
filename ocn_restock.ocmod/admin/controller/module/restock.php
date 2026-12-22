<?php
namespace Opencart\Admin\Controller\Extension\OcnRestock\Module;

class Restock extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_restock/module/restock';
	private const GROUP = 'module_restock';
	private const HISTORY = ['type' => 'setting', 'group' => self::GROUP, 'stores' => true];

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->language(self::ROUTE);
			$this->load->model('extension/ocn_restock/kit/setup');
			$this->model_extension_ocn_restock_kit_setup->install();
			$this->load->model('extension/ocn_restock/restock_setup');
			$this->model_extension_ocn_restock_restock_setup->install();
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/module')) {
			$this->load->model('extension/ocn_restock/restock_setup');
			$this->model_extension_ocn_restock_restock_setup->uninstall();
			$this->load->model('extension/ocn_restock/kit/setup');
			$this->model_extension_ocn_restock_kit_setup->uninstall();
		}
	}

	private function storeId(array $stores): int {
		$id = filter_var($this->request->get['store_id'] ?? 0, FILTER_VALIDATE_INT);
		return $id !== false && isset($stores[$id]) ? $id : -1;
	}

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_restock/kit/settings_history');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->model('extension/ocn_restock/restock_setup');
		$setup = $this->model_extension_ocn_restock_restock_setup;
		$stores = $setup->stores();
		$id = $this->storeId($stores);
		$token = 'user_token=' . $this->session->data['user_token'];
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		if ($id < 0) {
			$this->session->data['error'] = $this->language->get('error_store');
			$this->response->redirect($data['back']);
			return;
		}

		$data['can_modify'] = $this->user->hasPermission('modify', self::ROUTE);
		if ($data['can_modify']) {
			$this->load->model('extension/ocn_restock/kit/setup');
			$this->model_extension_ocn_restock_kit_setup->ensure();
			$setup->install();
		}

		$this->load->model('setting/setting');
		$this->load->model('setting/cron');
		$data['store_id'] = $id;
		$data['status'] = $this->model_setting_setting->getValue('module_restock_status', $id);
		$data['cron'] = $this->model_setting_cron->getCronByCode('ocn_restock');
		$data['stores'] = [];
		foreach ($stores as $store => $name) {
			$data['stores'][$store] = [
				'name' => $name,
				'href' => $this->url->link(self::ROUTE, $token . '&store_id=' . $store)
			];
		}
		$data['totals'] = $setup->totals();
		$query = $token . '&store_id=' . $id;
		$data['save'] = $this->url->link(self::ROUTE . '.save', $query);
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $data['back']],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $query)]
		];

		$this->load->model('extension/ocn_restock/kit/version');
		$data['version_panel'] = $this->model_extension_ocn_restock_kit_version->panel(self::ROUTE);
		$data['settings_history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $query);
		$view = dirname(__DIR__, 2) . '/view/';
		foreach (['restock', 'kit/settings-history'] as $file) {
			$this->document->addStyle('../extension/ocn_restock/admin/view/stylesheet/' . $file . '.css?v=' . filemtime($view . 'stylesheet/' . $file . '.css'));
		}
		$data['script_revision'] = filemtime($view . 'javascript/restock.js');
		$data['settings_history_revision'] = filemtime($view . 'javascript/kit/settings-history.js');

		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_restock/system/library/kit/notice.php')((string)$this->config->get('config_language_admin'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	private function valid(array $settings): bool {
		return count($settings) === 1 && in_array($settings['module_restock_status'] ?? null, ['0', '1'], true);
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->response->addHeader('Content-Type: application/json');
		$this->load->model('extension/ocn_restock/restock_setup');
		$id = $this->storeId($this->model_extension_ocn_restock_restock_setup->stores());
		$settings = ['module_restock_status' => $this->request->post['module_restock_status'] ?? null];

		if ($this->request->server['REQUEST_METHOD'] !== 'POST' || !$this->user->hasPermission('modify', self::ROUTE)) {
			$json = ['error' => ['warning' => $this->language->get('error_permission')]];
		} elseif ($id < 0 || filter_var($this->request->post['store_id'] ?? $id, FILTER_VALIDATE_INT) !== $id) {
			$json = ['error' => ['warning' => $this->language->get('error_store')]];
		} elseif (!$this->valid($settings)) {
			$json = ['error' => ['warning' => $this->language->get('error_settings')]];
		} else {
			$this->load->model('setting/setting');
			$this->load->model('extension/ocn_restock/kit/settings_history');
			$history = $this->model_extension_ocn_restock_kit_settings_history;
			$before = $history->read('restock', $id, self::HISTORY);
			$this->model_setting_setting->editSetting(self::GROUP, $settings, $id);
			$history->record('restock', $id, $before, self::HISTORY);
			$json = ['success' => $this->language->get('text_success')];
		}

		$this->response->setOutput(json_encode($json));
	}

	public function settingsHistory(): void {
		$this->load->language(self::ROUTE);
		$id = filter_var($this->request->get['store_id'] ?? 0, FILTER_VALIDATE_INT);
		if ($id === false || filter_var($this->request->post['id'] ?? '', FILTER_VALIDATE_INT) !== $id) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode(['error' => $this->language->get('error_store')]));
			return;
		}

		$this->load->model('extension/ocn_restock/kit/settings_history');
		$this->model_extension_ocn_restock_kit_settings_history->handle('restock', self::HISTORY + [
			'validate' => fn(array $settings, int $id): array => $this->valid($settings) ? [] : [$this->language->get('error_settings')]
		]);
	}

	public function release(): void {
		$this->load->model('extension/ocn_restock/kit/version');
		$this->model_extension_ocn_restock_kit_version->endpoint(self::ROUTE);
	}
}
