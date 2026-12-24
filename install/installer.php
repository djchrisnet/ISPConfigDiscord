<?php
// Discord Monitoring extension installer

class discord_installer extends extension_installer_base {

	public function install() {
		return true;
	}

	public function update() {
		return true;
	}

	public function uninstall() {
		return true;
	}

	public function enable($name = 'discord') {
		global $app;

		// Local installs skip install_extension(), so load the schema or pending migrations here
		if(!is_file($this->extension_basedir.'/'.$name.'/dbversion')) {
			if(!$app->extension_installer->load_install_sql($name)) return false;
		} elseif(!$app->extension_installer->run_sql_migrations($name)) {
			return false;
		}

		return $app->extension_installer->enable_files($name);
	}

	public function disable($name = 'discord') {
		global $app;
		return $app->extension_installer->disable_files($name);
	}
}
