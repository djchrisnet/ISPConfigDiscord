<?php
require_once '../../lib/config.inc.php';
require_once '../../lib/app.inc.php';

$tform_def_file = 'form/discord_webhook.tform.php';

$app->auth->check_module_permissions('admin');
if (!$app->auth->is_admin()) die('Allowed for administrators only.');

$app->uses('tpl,tform');
$app->load('tform_actions');

class page_action extends tform_actions {
	function onShow() {
		$this->id = 1;
		parent::onShow();
	}
	function onSubmit() {
		$this->id = 1;
		$_POST['id'] = 1;
		parent::onSubmit();
	}
}

$page = new page_action;
$page->onLoad();
