<?php
/**
 * Discord Monitoring: reports monitor_data state changes to a Discord webhook.
 */

class cronjob_discord_monitor extends cronjob {

	protected $_schedule = '*/5 * * * *';
	protected $_run_at_new = true;

	private $cfg;
	private $queue = array();
	private $wait = 0;
	private $waited = 0;
	private $pause = 0;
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
			$this->deliver();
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
				if(!isset($row['data'][$k]) || !is_scalar($row['data'][$k]) || (int)$row['data'][$k] == -1) continue;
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
				$lvl == 'ok' ? $this->t('msg_raid_ok') : $this->code($this->output($row)));
		}

		// OS updates
		if($c['check_updates'] == 'y' && ($row = $this->latest($sid, 'system_update'))) {
			$lvl = $this->level($row['state']);
			if($lvl == 'critical') $lvl = 'warning';
			$out = $this->output($row);
			$n = preg_match_all('/^Inst /m', $out);
			$this->evaluate($sid, $sn, 'updates', $lvl, $this->t('title_updates'),
				$lvl == 'ok' ? $this->t('msg_updates_ok') : ($n ? $this->t('msg_updates_count', array('{count}' => $n))."\n" : '').$this->code($out));
		}

		// Disk usage
		if($c['check_disk'] == 'y' && ($row = $this->latest($sid, 'disk_usage'))) {
			$lvl = $this->level($row['state']);
			if($lvl == 'info') $lvl = 'ok';
			$lines = array();
			if(is_array($row['data'])) {
				foreach($row['data'] as $d) {
					if(is_array($d) && isset($d['percent'], $d['mounted']) && is_scalar($d['percent']) && is_scalar($d['mounted']) && (int)$d['percent'] >= 80) $lines[] = $this->t('msg_disk_line', array('{mount}' => $d['mounted'], '{percent}' => $d['percent']));
				}
			}
			$this->evaluate($sid, $sn, 'disk', $lvl, $this->t('title_disk'),
				$lvl == 'ok' ? $this->t('msg_disk_ok') : ($lines ? implode("\n", $lines) : $this->t('msg_disk_critical')));
		}

		// ISPConfig version
		if($c['check_ispc'] == 'y' && $this->latest_ispc != '' && ($row = $this->latest($sid, 'ispc_info')) && is_array($row['data']) && !empty($row['data']['version']) && is_string($row['data']['version'])) {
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
			$cnt = (is_array($row['data']) && isset($row['data']['requests']) && is_scalar($row['data']['requests'])) ? (int)$row['data']['requests'] : 0;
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
		$item = null;
		if($level != 'ok') {
			if($old['state'] != $level) {
				$notify = true;
			} elseif($reminder > 0 && $this->now - (int)$old['last_notified'] >= $reminder) {
				$notify = true;
				$title = $this->t('prefix_reminder').' '.$title;
			}
			if($notify) $item = $this->embed($title, $text, $level, $sn);
		} elseif($old['state'] != 'ok') {
			if($this->cfg['notify_recovery'] == 'y') $item = $this->embed($this->t('prefix_resolved').' '.$title, $text, 'ok', $sn);
			$notify = true;
		}

		if($item) {
			$this->queue[] = array('embed' => $item, 'sid' => $sid, 'key' => $key, 'level' => $level);
			return;
		}
		$this->saveState($sid, $key, $level, $notify ? $this->now : (int)$old['last_notified']);
	}


	/**
	 * Root must not include files the panel user can write, so this is a separate copy. English is the fallback.
	 */
	private function loadLanguage($lang) {
		$dir = '/usr/local/ispconfig/server/lib/discord_lang/';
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
		if(is_array($d)) $d = implode("\n", array_filter($d, 'is_scalar'));
		return is_scalar($d) ? trim((string)$d) : '';
	}

	private function embed($title, $text, $level, $server) {
		$colors = array('critical' => 0xE74C3C, 'warning' => 0xE67E22, 'info' => 0x3498DB, 'ok' => 0x2ECC71);
		$icons = array('critical' => "\u{1F534}", 'warning' => "\u{1F7E0}", 'info' => "\u{1F535}", 'ok' => "\u{1F7E2}");
		if(mb_strlen($text, 'UTF-8') > 3500) $text = mb_substr($text, 0, 3500, 'UTF-8')."\n...";
		return array(
			'title' => mb_substr($icons[$level].' '.$title, 0, 250, 'UTF-8'),
			'description' => $text,
			'color' => $colors[$level],
			'footer' => array('text' => 'ISPConfig • '.$server),
			'timestamp' => gmdate('c'),
		);
	}

	/**
	 * Send the queue and save each state only after Discord accepted it. The rest is retried on the next run.
	 */
	private function deliver() {
		global $app;

		if(!$this->queue) return;

		$url_id = substr(sha1($this->cfg['webhook_url']), 0, 20);
		$pause = $app->db->queryOneRecord("SELECT `state`, `last_notified` FROM `discord_webhook_state` WHERE `server_id` = 0 AND `check_key` = 'webhook_pause'");
		if(is_array($pause) && $pause['state'] == $url_id && (int)$pause['last_notified'] > $this->now) return;

		foreach($this->batches($this->queue) as $batch) {
			if(!$this->sendBatch($batch)) break;
		}
		if($this->pause > 0) {
			$app->db->query("REPLACE INTO `discord_webhook_state` (`server_id`, `check_key`, `state`, `last_notified`) VALUES (0, 'webhook_pause', ?, ?)", $url_id, time() + $this->pause);
		}
	}

	/**
	 * Discord limits per message: 10 embeds and 6000 characters over all embeds.
	 */
	private function batches($queue) {
		$batches = array();
		$batch = array();
		$size = 0;
		foreach($queue as $item) {
			$e = $item['embed'];
			$len = $this->len($e['title']) + $this->len($e['description']) + $this->len($e['footer']['text']);
			if($batch && (count($batch) >= 10 || $size + $len > 5900)) {
				$batches[] = $batch;
				$batch = array();
				$size = 0;
			}
			$batch[] = $item;
			$size += $len;
		}
		if($batch) $batches[] = $batch;
		return $batches;
	}

	private function sendBatch($batch) {
		global $app;

		list($code, $res) = $this->post(array_column($batch, 'embed'));

		if($code >= 200 && $code < 300) {
			foreach($batch as $i) $this->saveState($i['sid'], $i['key'], $i['level'], $this->now);
			return true;
		}

		if($code == 400) {
			// One invalid embed rejects the whole message, so find it and drop only that one
			if(count($batch) > 1) {
				foreach($batch as $i) {
					if(!$this->sendBatch(array($i))) return false;
				}
				return true;
			}
			$app->log('Discord Monitoring: message rejected (HTTP 400): '.$res, LOGLEVEL_WARN);
			$this->saveState($batch[0]['sid'], $batch[0]['key'], $batch[0]['level'], $this->now);
			return true;
		}

		// Webhook deleted or blocked: Discord asks not to keep calling it
		if(in_array($code, array(401, 403, 404))) $this->pause = 86400;

		$app->log('Discord Monitoring: webhook failed (HTTP '.$code.'): '.$res.($this->pause ? ' Next attempt in '.$this->pause.' seconds.' : ''), LOGLEVEL_WARN);
		return false;
	}

	/**
	 * Returns HTTP code and response. Waits at most 30 seconds per run for rate limits.
	 */
	private function post($embeds) {
		// Discord rejects names containing "discord" or "clyde"
		$name = trim((string)$this->cfg['bot_name']);
		if($name == '' || preg_match('/discord|clyde/i', $name)) $name = 'ISPConfig Monitor';

		$payload = array('username' => $name, 'embeds' => $embeds);
		$mention = trim(html_entity_decode($this->cfg['mention'], ENT_QUOTES, 'UTF-8'));
		if($mention != '') {
			$payload['content'] = $mention;
			$payload['allowed_mentions'] = array('parse' => array('everyone', 'roles', 'users'));
		}

		$code = 0;
		$res = '';
		for($try = 0; $try < 3; $try++) {
			if($this->wait > 0) {
				if($this->waited + $this->wait > 30) {
					$this->pause = (int)ceil($this->wait);
					return array(429, 'rate limit');
				}
				usleep((int)($this->wait * 1000000));
				$this->waited += $this->wait;
				$this->wait = 0;
			}

			$headers = array();
			// wait=true: Discord confirms that the message was really saved
			$ch = curl_init($this->cfg['webhook_url'].'?wait=true');
			curl_setopt_array($ch, array(
				CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
				CURLOPT_POSTFIELDS => json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_TIMEOUT => 15,
				CURLOPT_HEADERFUNCTION => function($ch, $line) use (&$headers) {
					$p = explode(':', $line, 2);
					if(count($p) == 2) $headers[strtolower(trim($p[0]))] = trim($p[1]);
					return strlen($line);
				},
			));
			$res = curl_exec($ch);
			$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			if($res === false) $res = curl_error($ch);
			if(PHP_VERSION_ID < 80000) curl_close($ch);

			if($code != 429) {
				// Limit used up: wait before the next message instead of running into a 429
				if(isset($headers['x-ratelimit-remaining'], $headers['x-ratelimit-reset-after']) && (int)$headers['x-ratelimit-remaining'] == 0) {
					$this->wait = max(0, (float)$headers['x-ratelimit-reset-after']) + 0.1;
				}
				break;
			}

			$j = json_decode((string)$res, true);
			$after = is_array($j) && isset($j['retry_after']) ? $j['retry_after'] : (isset($headers['retry-after']) ? $headers['retry-after'] : 1);
			$this->wait = (is_numeric($after) ? max(0, (float)$after) : 1) + 0.1;
		}
		return array($code, mb_substr((string)$res, 0, 300, 'UTF-8'));
	}

	private function saveState($sid, $key, $level, $notified) {
		global $app;
		$app->db->query("REPLACE INTO `discord_webhook_state` (`server_id`, `check_key`, `state`, `last_notified`) VALUES (?, ?, ?, ?)", $sid, $key, $level, $notified);
	}

	// Upper bound of what Discord counts, emojis are counted twice
	private function len($s) {
		return (int)(strlen(mb_convert_encoding((string)$s, 'UTF-16LE', 'UTF-8')) / 2);
	}

	// Code block that the content cannot close
	private function code($s) {
		$s = str_replace('```', '` ` `', $s);
		if(mb_strlen($s, 'UTF-8') > 3000) $s = mb_substr($s, 0, 3000, 'UTF-8')."\n...";
		return "```\n".$s."\n```";
	}
}
