<?php
/**
 * Discord Monitoring: reports monitor_data state changes to a Discord webhook.
 */

class cronjob_discord_monitor extends cronjob {

	protected $_schedule = '*/5 * * * *';
	protected $_run_at_new = true;

	private $cfg;
	private $embeds = array();
	private $now;
	private $latest_ispc = '';
	private $wb = array();

	private $service_names = array(
		'webserver' => 'Webserver', 'ftpserver' => 'FTP Server', 'smtpserver' => 'SMTP Server',
		'pop3server' => 'POP3 Server', 'imapserver' => 'IMAP Server', 'bindserver' => 'DNS Server',
		'mysqlserver' => 'MySQL/MariaDB', 'mongodbserver' => 'MongoDB',
	);

	public function onRunJob() {
		global $app;

		// Run only where the master database is local
		if($app->dbmaster !== $app->db) {
			parent::onRunJob();
			return;
		}

		$this->cfg = $app->db->queryOneRecord("SELECT * FROM `discord_webhook` WHERE `id` = 1");
		if(is_array($this->cfg) && $this->cfg['active'] == 'y' && $this->cfg['webhook_url'] != '') {
			$this->now = time();
			$this->loadLanguage($this->cfg['language']);
			$servers = $app->db->queryAllRecords("SELECT `server_id`, `server_name` FROM `server` WHERE `active` = 1");
			if($this->cfg['check_ispc'] == 'y') $this->latest_ispc = $this->getLatestIspcVersion();
			if(is_array($servers)) {
				foreach($servers as $srv) $this->checkServer((int)$srv['server_id'], $srv['server_name']);
			}
			foreach(array_chunk($this->embeds, 10) as $chunk) $this->send($chunk);
		}

		parent::onRunJob();
	}


	private function checkServer($sid, $sn) {
		global $app;
		$c = $this->cfg;

		// No recent monitor data
		if($c['check_stale'] == 'y') {
			$r = $app->db->queryOneRecord("SELECT MAX(`created`) AS m FROM `monitor_data` WHERE `server_id` = ?", $sid);
			$last = (is_array($r) && $r['m']) ? (int)$r['m'] : 0;
			$age = $last ? $this->now - $last : PHP_INT_MAX;
			$lvl = $age > 1800 ? 'critical' : 'ok';
			$txt = $lvl == 'ok' ? $this->t('msg_stale_ok')
				: ($last ? $this->t('msg_stale_since', array('{minutes}' => round($age / 60))) : $this->t('msg_stale_never'));
			$this->evaluate($sid, $sn, 'stale', $lvl, $this->t('title_stale'), $txt);
		}

		// Services: 1 = up, 0 = down, -1 = not installed
		if($c['check_services'] == 'y' && ($row = $this->latest($sid, 'services')) && is_array($row['data'])) {
			foreach($this->service_names as $k => $label) {
				if(!isset($row['data'][$k]) || (int)$row['data'][$k] == -1) continue;
				$up = (int)$row['data'][$k] == 1;
				$v = array('{service}' => $label);
				$this->evaluate($sid, $sn, 'svc_'.$k, $up ? 'ok' : 'critical', $this->t('title_service', $v),
					$this->t($up ? 'msg_service_ok' : 'msg_service_down', $v));
			}
		}

		// RAID: info = resync, critical = degraded, error = failed
		if($c['check_raid'] == 'y' && ($row = $this->latest($sid, 'raid_state'))) {
			$lvl = $this->level($row['state']);
			$this->evaluate($sid, $sn, 'raid', $lvl, $this->t($lvl == 'info' ? 'title_raid_sync' : 'title_raid'),
				$lvl == 'ok' ? $this->t('msg_raid_ok') : "```\n".$this->output($row)."\n```");
		}

		// OS updates
		if($c['check_updates'] == 'y' && ($row = $this->latest($sid, 'system_update'))) {
			$lvl = $this->level($row['state']);
			if($lvl == 'critical') $lvl = 'warning';
			$out = $this->output($row);
			$n = preg_match_all('/^Inst /m', $out);
			$this->evaluate($sid, $sn, 'updates', $lvl, $this->t('title_updates'),
				$lvl == 'ok' ? $this->t('msg_updates_ok') : ($n ? $this->t('msg_updates_count', array('{count}' => $n))."\n" : '')."```\n".$out."\n```");
		}

		// Disk usage
		if($c['check_disk'] == 'y' && ($row = $this->latest($sid, 'disk_usage'))) {
			$lvl = $this->level($row['state']);
			if($lvl == 'info') $lvl = 'ok';
			$lines = array();
			if(is_array($row['data'])) {
				foreach($row['data'] as $d) {
					if(is_array($d) && isset($d['percent'], $d['mounted']) && (int)$d['percent'] >= 80) $lines[] = $this->t('msg_disk_line', array('{mount}' => $d['mounted'], '{percent}' => $d['percent']));
				}
			}
			$this->evaluate($sid, $sn, 'disk', $lvl, $this->t('title_disk'),
				$lvl == 'ok' ? $this->t('msg_disk_ok') : ($lines ? implode("\n", $lines) : $this->t('msg_disk_critical')));
		}

		// ISPConfig version
		if($c['check_ispc'] == 'y' && $this->latest_ispc != '' && ($row = $this->latest($sid, 'ispc_info')) && !empty($row['data']['version'])) {
			$inst = $row['data']['version'];
			$old = version_compare($this->latest_ispc, $inst, '>');
			$v = array('{installed}' => $inst, '{latest}' => $this->latest_ispc);
			$this->evaluate($sid, $sn, 'ispc', $old ? 'info' : 'ok', $this->t('title_ispc'),
				$this->t($old ? 'msg_ispc_update' : 'msg_ispc_ok', $v));
		}

		// Mail Queue
		if($c['check_mailq'] == 'y' && ($row = $this->latest($sid, 'mailq'))) {
			$lvl = $this->level($row['state']);
			if($lvl == 'info') $lvl = 'ok';
			$cnt = (is_array($row['data']) && isset($row['data']['requests'])) ? (int)$row['data']['requests'] : 0;
			$this->evaluate($sid, $sn, 'mailq', $lvl, $this->t('title_mailq'),
				$this->t($lvl == 'ok' ? 'msg_mailq_ok' : 'msg_mailq', array('{count}' => $cnt)));
		}
	}

	/**
	 * Latest ISPConfig version, cached for 6 hours in discord_webhook_state (server_id 0).
	 */
	private function getLatestIspcVersion() {
		global $app;

		$cache = $app->db->queryOneRecord("SELECT `state`, `last_notified` FROM `discord_webhook_state` WHERE `server_id` = 0 AND `check_key` = 'ispc_latest'");
		$cached = is_array($cache) ? $cache['state'] : '';
		if($cached != '' && $this->now - (int)$cache['last_notified'] < 21600) return $cached;

		$ch = curl_init('https://www.ispconfig.org/downloads/ispconfig3_version.txt');
		curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS));
		$v = trim((string)curl_exec($ch));
		$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		if(PHP_VERSION_ID < 80000) curl_close($ch);

		if($code != 200 || strlen($v) > 20 || !preg_match('/^[0-9]+(\.[0-9]+)*[a-z0-9]*$/i', $v)) {
			$app->log('Discord Monitoring: could not fetch the latest ISPConfig version (HTTP '.$code.')', LOGLEVEL_WARN);
			return $cached;
		}

		// New release: reset state so every outdated server is notified again
		if($cached != '' && $v != $cached) $app->db->query("DELETE FROM `discord_webhook_state` WHERE `check_key` = 'ispc'");

		$app->db->query("REPLACE INTO `discord_webhook_state` (`server_id`, `check_key`, `state`, `last_notified`) VALUES (0, 'ispc_latest', ?, ?)", $v, $this->now);
		return $v;
	}


	private function evaluate($sid, $sn, $key, $level, $title, $text) {
		global $app;

		$old = $app->db->queryOneRecord("SELECT `state`, `last_notified` FROM `discord_webhook_state` WHERE `server_id` = ? AND `check_key` = ?", $sid, $key);
		if(!is_array($old)) $old = array('state' => 'ok', 'last_notified' => 0);
		$reminder = max(0, (int)$this->cfg['reminder_hours']) * 3600;

		$notify = false;
		if($level != 'ok') {
			if($old['state'] != $level) {
				$notify = true;
			} elseif($reminder > 0 && $this->now - (int)$old['last_notified'] >= $reminder) {
				$notify = true;
				$title = $this->t('prefix_reminder').' '.$title;
			}
			if($notify) $this->embeds[] = $this->embed($title, $text, $level, $sn);
		} elseif($old['state'] != 'ok') {
			if($this->cfg['notify_recovery'] == 'y') $this->embeds[] = $this->embed($this->t('prefix_resolved').' '.$title, $text, 'ok', $sn);
			$notify = true;
		}

		$app->db->query("REPLACE INTO `discord_webhook_state` (`server_id`, `check_key`, `state`, `last_notified`) VALUES (?, ?, ?, ?)",
			$sid, $key, $level, $notify ? $this->now : (int)$old['last_notified']);
	}


	/**
	 * Messages share the panel language files, English is the fallback.
	 */
	private function loadLanguage($lang) {
		$dir = '/usr/local/ispconfig/interface/web/discord/lib/lang/';
		$wb = array();
		include $dir.'en_discord_webhook.lng';
		if(preg_match('/^[a-z]{2}$/', (string)$lang) && $lang != 'en' && is_file($dir.$lang.'_discord_webhook.lng')) {
			include $dir.$lang.'_discord_webhook.lng';
		}
		$this->wb = $wb;
	}

	private function t($key, $vars = array()) {
		return strtr(isset($this->wb[$key]) ? $this->wb[$key] : $key, $vars);
	}

	private function latest($sid, $type) {
		global $app;
		$r = $app->db->queryOneRecord("SELECT `state`, `data` FROM `monitor_data` WHERE `server_id` = ? AND `type` = ? ORDER BY `created` DESC", $sid, $type);
		if(!is_array($r)) return null;
		$r['data'] = @unserialize($r['data'], array('allowed_classes' => false));
		return $r;
	}

	private function level($state) {
		switch($state) {
			case 'critical': case 'error': return 'critical';
			case 'warning': return 'warning';
			case 'info': return 'info';
			default: return 'ok';
		}
	}

	private function output($row) {
		$d = $row['data'];
		if(is_array($d) && isset($d['output'])) $d = $d['output'];
		if(is_array($d)) $d = implode("\n", $d);
		return trim((string)$d);
	}

	private function embed($title, $text, $level, $server) {
		$colors = array('critical' => 0xE74C3C, 'warning' => 0xE67E22, 'info' => 0x3498DB, 'ok' => 0x2ECC71);
		$icons = array('critical' => "\u{1F534}", 'warning' => "\u{1F7E0}", 'info' => "\u{1F535}", 'ok' => "\u{1F7E2}");
		if(mb_strlen($text) > 3500) $text = mb_substr($text, 0, 3500)."\n...";
		return array(
			'title' => $icons[$level].' '.$title,
			'description' => $text,
			'color' => $colors[$level],
			'footer' => array('text' => 'ISPConfig • '.$server),
			'timestamp' => gmdate('c'),
		);
	}

	private function send($embeds) {
		global $app;

		$payload = array('username' => $this->cfg['bot_name'] != '' ? $this->cfg['bot_name'] : 'ISPConfig Monitor', 'embeds' => $embeds);
		$mention = trim(html_entity_decode($this->cfg['mention'], ENT_QUOTES, 'UTF-8'));
		if($mention != '') {
			$payload['content'] = $mention;
			$payload['allowed_mentions'] = array('parse' => array('everyone', 'roles', 'users'));
		}

		for($try = 0; $try < 3; $try++) {
			$ch = curl_init($this->cfg['webhook_url']);
			curl_setopt_array($ch, array(
				CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
				CURLOPT_POSTFIELDS => json_encode($payload),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_TIMEOUT => 15,
			));
			$res = curl_exec($ch);
			$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			if(PHP_VERSION_ID < 80000) curl_close($ch);

			if($code >= 200 && $code < 300) return true;
			if($code == 429) {
				$j = json_decode((string)$res, true);
				usleep((int)((isset($j['retry_after']) ? $j['retry_after'] : 1) * 1000000) + 100000);
				continue;
			}
			$app->log('Discord Monitoring: webhook failed (HTTP '.$code.'): '.$res, LOGLEVEL_WARN);
			return false;
		}
		return false;
	}
}
