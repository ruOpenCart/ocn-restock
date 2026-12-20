<?php
namespace Opencart\Catalog\Controller\Extension\OcnRestock\Event;

class Restock extends \Opencart\System\Engine\Controller {
	// Route old email links before dispatch, even after removal of the theme.
	public function legacy(string &$route, array &$args): void {
		foreach (['confirm', 'unsubscribe'] as $action) {
			if ($route === 'extension/ocn_theme_ai_simple/product/restock.' . $action) {
				$route = 'extension/ocn_restock/product/restock.' . $action;
				return;
			}
		}
	}

	public function form(string &$route, array &$data): void {
		$id = (int)($data['product_id'] ?? 0);
		if (!$id || !$this->config->get('module_restock_status') || ($this->request->get['route'] ?? '') !== 'product/product') {
			return;
		}
		$this->load->model('extension/ocn_restock/catalog/restock');
		$form = $this->model_extension_ocn_restock_catalog_restock->getForm($id);
		if (!$form) {
			return;
		}
		$policy = (int)$this->config->get('other_privacy_policy_information_id');
		if ($policy) {
			$this->load->model('catalog/information');
			if ($this->model_catalog_information->getInformation($policy)) {
				$form['policy'] = $this->url->link('information/information', [
					'language' => $this->config->get('config_language'), 'information_id' => $policy
				]);
			}
		}
		$view = 'extension/ocn_restock/product/restock';
		$this->load->language($view, 'restock');
		$fields = ['ocn_restock' => $form, 'product_id' => $id];
		foreach ($this->language->all() as $key => $value) {
			if (str_starts_with($key, 'restock_text_ocn_restock_')) {
				$fields[substr($key, 8)] = $value;
			}
		}
		$data['ocn_restock_html'] = $this->load->view($view, $fields);
		$this->response->addHeader('Cache-Control: private, no-store');
	}

	public function inject(string &$route, array &$data, string &$output): void {
		$html = $data['ocn_restock_html'] ?? '';
		if (!$html || str_contains($output, 'id="form-restock"')) {
			return;
		}
		// On the standard template the purchase form has no module position.
		// Keep the alert fields outside the cart form.
		$start = strpos($output, 'id="form-product"');
		if ($start !== false && ($end = strpos($output, '</form>', $start)) !== false) {
			$output = substr_replace($output, $html, $end + 7, 0);
		}
	}
}
