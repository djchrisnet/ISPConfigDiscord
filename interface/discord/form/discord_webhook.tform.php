<?php
$form['title']        = 'Discord Monitoring';
$form['description']  = '';
$form['name']         = 'discord_webhook';
$form['action']       = 'discord_webhook_edit.php';
$form['db_table']     = 'discord_webhook';
$form['db_table_idx'] = 'id';
$form['db_history']   = 'no';
$form['tab_default']  = 'webhook';
$form['list_default'] = 'discord_webhook_edit.php?id=1';
$form['auth']         = 'no'; // access is restricted by is_admin()

$form['auth_preset']['userid']     = 0;
$form['auth_preset']['groupid']    = 0;
$form['auth_preset']['perm_user']  = 'riud';
$form['auth_preset']['perm_group'] = 'riud';
$form['auth_preset']['perm_other'] = '';

// Message languages: every shipped language file
$lang_names = array('de' => 'Deutsch', 'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'it' => 'Italiano', 'nl' => 'Nederlands', 'pl' => 'Polski', 'pt' => 'Português');
$lang_values = array();
foreach(glob(__DIR__.'/../lib/lang/*_discord_webhook.lng') as $f) {
	$l = substr(basename($f), 0, 2);
	$lang_values[$l] = isset($lang_names[$l]) ? $lang_names[$l] : $l;
}
ksort($lang_values);

$yn = array('datatype' => 'VARCHAR', 'formtype' => 'CHECKBOX', 'default' => 'y', 'value' => array(0 => 'n', 1 => 'y'));

$form['tabs']['webhook'] = array(
	'title'    => 'Webhook',
	'width'    => 100,
	'template' => 'templates/discord_webhook_edit.htm',
	'fields'   => array(
		'active' => array('datatype' => 'VARCHAR', 'formtype' => 'CHECKBOX', 'default' => 'n', 'value' => array(0 => 'n', 1 => 'y')),
		'webhook_url' => array(
			'datatype' => 'VARCHAR', 'formtype' => 'TEXT', 'default' => '', 'value' => '', 'width' => '60', 'maxlength' => '512',
			'filters' => array(0 => array('event' => 'SAVE', 'type' => 'TRIM')),
			'validators' => array(0 => array(
				'type'   => 'REGEX',
				'regex'  => '/^(https:\/\/(ptb\.|canary\.)?(discord|discordapp)\.com\/api\/webhooks\/[0-9]+\/[A-Za-z0-9_\-]+)?$/',
				'errmsg' => 'webhook_url_error_regex'
			)),
		),
		'bot_name' => array(
			'datatype' => 'VARCHAR', 'formtype' => 'TEXT', 'default' => 'ISPConfig Monitor', 'value' => '', 'width' => '30', 'maxlength' => '80',
			'filters' => array(0 => array('event' => 'SAVE', 'type' => 'TRIM')),
			'validators' => array(0 => array('type' => 'REGEX', 'regex' => '/^(?!.*(discord|clyde)).{0,80}$/iu', 'errmsg' => 'bot_name_error_regex')),
		),
		'mention' => array(
			'datatype' => 'VARCHAR', 'formtype' => 'TEXT', 'default' => '', 'value' => '', 'width' => '30', 'maxlength' => '80',
			'filters' => array(0 => array('event' => 'SAVE', 'type' => 'TRIM')),
			'validators' => array(0 => array('type' => 'REGEX', 'regex' => '/^(@everyone|@here|<@&?[0-9]+>)?$/', 'errmsg' => 'mention_error_regex')),
		),
		'language' => array('datatype' => 'VARCHAR', 'formtype' => 'SELECT', 'default' => 'en', 'value' => $lang_values),
		'check_services'  => $yn,
		'check_raid'      => $yn,
		'check_updates'   => $yn,
		'check_disk'      => $yn,
		'check_mailq'     => array_merge($yn, array('default' => 'n')),
		'check_stale'     => $yn,
		'check_ispc'      => $yn,
		'notify_recovery' => $yn,
		'reminder_hours' => array(
			'datatype' => 'INTEGER', 'formtype' => 'TEXT', 'default' => '24', 'value' => '', 'width' => '5', 'maxlength' => '5',
			'validators' => array(0 => array('type' => 'ISINT', 'errmsg' => 'reminder_hours_error_int')),
		),
	)
);
