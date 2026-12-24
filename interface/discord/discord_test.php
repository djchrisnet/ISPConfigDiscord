<?php
require_once '../../lib/config.inc.php';
require_once '../../lib/app.inc.php';

$app->auth->check_module_permissions('admin');
if (!$app->auth->is_admin()) die('Allowed for administrators only.');
$app->auth->csrf_token_check();

function discord_lang($lang) {
	$wb = array();
	include __DIR__.'/lib/lang/en_discord_webhook.lng';
	if (preg_match('/^[a-z]{2}$/', (string)$lang) && is_file(__DIR__.'/lib/lang/'.$lang.'_discord_webhook.lng')) include __DIR__.'/lib/lang/'.$lang.'_discord_webhook.lng';
	return $wb;
}

$ui = discord_lang($app->functions->check_language($_SESSION['s']['language']));
$cfg = $app->db->queryOneRecord("SELECT * FROM discord_webhook WHERE id = 1");

if (!$cfg || $cfg['webhook_url'] === '') {
	$ok = false;
	$msg = $ui['test_no_url_txt'];
} else {
	$txt = discord_lang($cfg['language']);
	// Discord rejects names containing "discord" or "clyde"
	$name = trim((string)$cfg['bot_name']);
	if ($name === '' || preg_match('/discord|clyde/i', $name)) $name = 'ISPConfig Monitor';
	$payload = array(
		'username' => $name,
		'embeds'   => array(array(
			'title'       => '✅ ' . $txt['test_title'],
			'description' => $txt['test_text'],
			'color'       => 0x2ECC71,
			'footer'      => array('text' => 'ISPConfig • ' . gethostname()),
			'timestamp'   => gmdate('c'),
		)),
	);
	// Mentions only ping from content, not from embeds
	$mention = trim(html_entity_decode($cfg['mention'], ENT_QUOTES, 'UTF-8'));
	if ($mention !== '') {
		$payload['content'] = $mention;
		$payload['allowed_mentions'] = array('parse' => array('everyone', 'roles', 'users'));
	}
	$ch = curl_init($cfg['webhook_url'] . '?wait=true');
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
		CURLOPT_POSTFIELDS => json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
		CURLOPT_TIMEOUT => 15,
	));
	$res  = curl_exec($ch);
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err  = curl_error($ch);
	if (PHP_VERSION_ID < 80000) curl_close($ch);
	$ok  = $code >= 200 && $code < 300;
	// Webhook works again: end a pause set by the cron job
	if ($ok) $app->db->query("DELETE FROM `discord_webhook_state` WHERE `server_id` = 0 AND `check_key` = 'webhook_pause'");
	$msg = $ok ? $ui['test_ok_txt'] : strtr($ui['test_error_txt'], array('{code}' => $code, '{error}' => $err ?: (string)$res));
}

echo '<div class="page-header"><h1>' . htmlspecialchars($ui['test_head_txt']) . '</h1></div>';
echo '<div class="alert alert-' . ($ok ? 'success' : 'danger') . '">' . htmlspecialchars($msg) . '</div>';
echo '<button class="btn btn-default formbutton-default" type="button" data-load-content="discord/discord_webhook_edit.php?id=1">' . htmlspecialchars($ui['btn_back_txt']) . '</button>';
