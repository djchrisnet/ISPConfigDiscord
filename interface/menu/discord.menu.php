<?php
// Adds "Discord Monitoring" to System > System
foreach($module['nav'] as $k => $nav) {
	if($nav['title'] == 'System') {
		$module['nav'][$k]['items'][] = array(
			'title'   => 'Discord Monitoring',
			'target'  => 'content',
			'link'    => 'discord/discord_webhook_edit.php?id=1',
			'html_id' => 'discord_webhook'
		);
		break;
	}
}
