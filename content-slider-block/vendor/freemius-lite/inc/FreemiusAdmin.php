<?php
/**
 * Freemius Lite — Admin logic + API client.
 *
 * Single file containing all server-side SDK functionality.
 *
 * @package BPlugins\FreemiusLite
 * @since   2.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/* =========================================================================
   Freemius_Lite  —  Minimal API client (multi-instance, scoped auth)
   ========================================================================= */

if (!class_exists('Freemius_Lite')) {
	class Freemius_Lite
	{

		const SDK_VERSION = '2.3.5';
		const API_ENDPOINT = 'https://api.bplugins.com/wp-json/freemius/v1/middleware/';

		private string $endpoint;
		private array $headers = [];

		public function __construct(?string $scope = null, ?int $id = null, ?string $pub = null, ?string $sec = null)
		{
			$this->endpoint = self::API_ENDPOINT . time();
			if ($scope && $id && $pub) {
				$this->headers = [
					'path' => '',
					'scope' => $scope,
					'id' => $id,
					'public' => $pub,
					'secret' => $sec ?? '',
					'Content-Type' => 'application/json',
				];
			}
		}

		/**
		 * Authenticated request.
		 *
		 * @param int $timeout Seconds. Lifecycle events pass a short one: plugin activation and
		 *                     deactivation wait for them.
		 */
		public function fs_api(string $path = '', string $method = 'GET', $body = [], int $timeout = 30): object
		{
			$this->headers['path'] = $path;
			$r = wp_remote_request($this->endpoint, [
				'method' => $method,
				'headers' => $this->headers,
				'body' => $body,
				'timeout' => $timeout,
				'sslverify' => true,
			]);
			if (is_wp_error($r)) {
				return (object) ['success' => false, 'error' => $r->get_error_message()];
			}
			$d = json_decode(wp_remote_retrieve_body($r));
			return is_object($d) ? $d : (object) ['success' => false];
		}

		/** Raw request with custom headers. */
		public function api(string $method = 'GET', $body = [], array $headers = []): object
		{
			$r = wp_remote_request($this->endpoint, [
				'method' => $method,
				'headers' => $headers,
				'body' => $body,
				'timeout' => 30,
				'sslverify' => true,
			]);
			if (is_wp_error($r)) {
				return (object) ['success' => false, 'error' => $r->get_error_message()];
			}
			$d = json_decode(wp_remote_retrieve_body($r));
			return is_object($d) ? $d : (object) ['success' => false];
		}

		public function plugin_activated(string $path, string $uid, string $version): object
		{
			global $wp_version;
			return $this->fs_api($path, 'PUT', wp_json_encode([
				'sdk_version' => self::SDK_VERSION,
				'platform_version' => $wp_version,
				'programming_language_version' => phpversion(),
				'url' => site_url(),
				'language' => get_locale(),
				'title' => get_bloginfo('name'),
				'version' => $version,
				'is_premium' => false,
				'is_active' => true,
				'is_uninstalled' => false,
				'uid' => $uid,
			]), 5);
		}

		public function plugin_deactivated(string $path, string $uid): object
		{
			return $this->fs_api($path, 'PUT', wp_json_encode(['is_active' => false, 'uid' => $uid]), 5);
		}

		/**
		 * Changes a tracking permission ("user": name and email; "site": diagnostic info and the
		 * activation/deactivation reports).
		 *
		 * Opting out is saved on the site first, so it takes effect even when the bPlugins server cannot
		 * be reached; the server is told afterwards. Opting in needs the server's answer.
		 *
		 * @return array{success: bool, message?: string}|false False when the site has no install keys.
		 */
		public function permission_update(array $fs_accounts, object $config, ?array $params = null)
		{
			$slug = $config->slug;
			$site_raw = $fs_accounts['sites'][$slug] ?? null;
			$site = $site_raw ? (object) $site_raw : null;

			if (!$site || !$params || empty($site->public_key) || empty($site->secret_key) || empty($site->install_id)) {
				$fs_accounts['plugin_data'][$slug]['is_anonymous'] = ['is' => true, 'timestamp' => time()];
				update_option('fs_lite_accounts', $fs_accounts, false);
				return false;
			}

			$keys = ['user' => ['is_user_tracking_allowed'], 'site' => ['is_site_tracking_allowed', 'is_events_tracking_allowed']];
			$permission = (string) ($params['permissions'] ?? '');
			if (!isset($keys[$permission])) {
				return ['success' => false, 'message' => 'Unknown permission.'];
			}
			$enable = !empty($params['is_enabled']);
			$data = (array) ($fs_accounts['plugin_data'][$slug] ?? []);

			if (!$enable) {
				foreach ($keys[$permission] as $key) {
					$data[$key] = false;
				}
				$fs_accounts['plugin_data'][$slug] = $data;
				update_option('fs_lite_accounts', $fs_accounts, false);
			}

			$headers = [
				'path' => '/permissions.json?' . http_build_query(['sdk_version' => self::SDK_VERSION, 'url' => site_url()]),
				'scope' => 'install',
				'id' => (int) $site->install_id,
				'public' => $site->public_key,
				'secret' => $site->secret_key,
				'Content-Type' => 'application/json',
			];
			$result = $this->api('PUT', wp_json_encode(['permissions' => $permission, 'is_enabled' => $enable]), $headers);
			$p = $result->data->permissions ?? null;

			if (!$enable) {
				// Already saved. A failed request is not an error for the admin: nothing more is sent
				// while the permission is off.
				return ['success' => true];
			}

			if (!is_object($p)) {
				$message = $result->data->message ?? ($result->error ?? 'The bPlugins server could not be reached. Please try again.');
				return ['success' => false, 'message' => (string) $message];
			}

			$data['is_user_tracking_allowed'] = (bool) ($p->user ?? false);
			$data['is_site_tracking_allowed'] = (bool) ($p->site ?? false);
			$data['is_events_tracking_allowed'] = (bool) ($p->site ?? false);
			$fs_accounts['plugin_data'][$slug] = $data;
			update_option('fs_lite_accounts', $fs_accounts, false);
			return ['success' => true];
		}
	}
}

/* =========================================================================
   FreemiusLiteAdmin  —  Flat admin class (replaces FS_Lite + FSActivate)
   ========================================================================= */

if (!class_exists('FreemiusLiteAdmin')) {
	class FreemiusLiteAdmin
	{

		const FS_VERSION = '2.3.5';
		const ACCOUNTS_KEY = 'fs_lite_accounts';
		const NONCE = 'fs_lite_nonce';

		protected object $config;
		protected string $prefix;
		protected string $plugin_file;
		protected string $base_name;
		protected string $plugin_name = '';
		protected string $version = '';
		protected string $path = '';
		protected bool $marketing = false;

		private ?array $cached_accounts = null;

		public function __construct(object $config, string $file)
		{
			$this->config = $config;
			$this->prefix = $config->slug;
			$this->plugin_file = $file;
			$this->base_name = plugin_basename($file);
			$this->path = $config->slug . '/' . basename($file);

			if (!function_exists('get_plugin_data')) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			add_action('init', [$this, 'init']);
			$this->register_hooks();
		}

		/**
		 * The opt-in screen's page name. It comes from the plugin's folder, which is what WordPress
		 * routes admin.php?page= by; the Freemius slug can differ (a Pro folder, a renamed folder).
		 */
		private function page_slug(): string
		{
			return dirname($this->base_name) . '-opt-in';
		}

		public function init(): void
		{
			$data = get_plugin_data($this->plugin_file);
			$this->plugin_name = $data['Name'] ?? '';
			$this->version = (string) ($data['Version'] ?? '');
			$this->config->version = $this->version;
		}

		/* ----- hook registration ----- */

		private function register_hooks(): void
		{
			// UI hooks — needed for the opt-in form itself (no remote calls).
			add_filter("plugin_action_links_{$this->base_name}", [$this, 'opt_in_link']);
			add_action('admin_init', [$this, 'maybe_redirect']);
			add_action('admin_enqueue_scripts', [$this, 'enqueue']);
			add_action('admin_footer', [$this, 'modal']);
			add_action('admin_notices', [$this, 'notice']);

			add_action('admin_menu', [$this, 'menu']);
			// Deleting plugins happens on the Plugins screen, so the uninstall callback is in place by then.
			add_action('load-plugins.php', [$this, 'register_uninstall']);

			// AJAX handlers — process opt-in form submissions (user-initiated only).
			add_action('wp_ajax_bsdk_fetch_info_' . $this->config->id, [$this, 'ajax_fetch_info']);
			add_action('wp_ajax_fs_lite_init_' . $this->config->id, [$this, 'ajax_fs_init']);
			add_action('wp_ajax_fs_notice_dismiss_' . $this->config->slug, [$this, 'ajax_dismiss']);

			/*
			 * Lifecycle hooks are always registered so WordPress can fire them.
			 * Remote calls inside the callbacks are gated by has_opted_in().
			 * No data is ever sent to external servers before opt-in.
			 * Ref: WordPress.org Plugin Guidelines 7 & 9.
			 */
			register_activation_hook($this->plugin_file, [$this, 'on_activate']);
			register_deactivation_hook($this->plugin_file, [$this, 'on_deactivate']);
		}

		/* ----- admin notice ----- */

		public function notice(): void
		{
			if (!$this->has_pending_notice() || !current_user_can('manage_options')) {
				return;
			}
			$n = $this->accounts()['admin_notices'][$this->config->slug]['activation_pending'] ?? [];
			printf(
				'<div id="%sFsLiteNotice" data-nonce="%s" data-slug="%s" data-notice="%s"></div>',
				esc_attr($this->prefix),
				esc_attr(wp_create_nonce(self::NONCE . '_' . $this->config->id)),
				esc_attr($this->config->slug),
				esc_attr(wp_json_encode($n))
			);
		}

		/* ----- AJAX handlers ----- */

		public function ajax_dismiss(): void
		{
			$this->verify_ajax();
			$a = $this->accounts();
			unset($a['admin_notices'][$this->config->slug]['activation_pending']);
			update_option(self::ACCOUNTS_KEY, $a, false);
			wp_send_json_success('dismissed');
		}

		public function ajax_fs_init(): void
		{
			$this->verify_ajax();
			try {
				$info = $this->post_array('info');
				$notice = $this->post_array('notice');
				$a = $this->accounts();

				if (($info['is_skip_activation'] ?? '') === 'true') {
					$site = $this->get_data();
					$has_keys = is_object($site) && !empty($site->secret_key) && !empty($site->public_key);
					if ($has_keys) {
						unset($a['plugin_data'][$this->config->slug]['is_anonymous']);
					} else {
						$a['plugin_data'][$this->config->slug]['is_anonymous'] = ['is' => true];
					}
				} else {
					// The keys come from the URL Freemius sends the admin back to. That URL carries the nonce
					// made on the opt-in screen. Without a valid nonce (a link from elsewhere, or an email
					// confirmation that took over a day) the admin must confirm on screen first. Nothing is
					// saved until then.
					$wpnonce = isset($info['_wpnonce']) ? (string) $info['_wpnonce'] : '';
					if (!wp_verify_nonce($wpnonce, $this->config->slug . '_activate_new') && '1' !== $this->post_field('confirmed')) {
						wp_send_json_error('confirm');
					}
					if (!$this->valid_keys($info)) {
						wp_send_json_error('invalid');
					}

					if (!empty($info['user_id'])) {
						$api = new Freemius_Lite('user', (int) $info['user_id'], $info['user_public_key'] ?? '', $info['user_secret_key'] ?? '');
						// Only checked, known fields are stored: the user comes from the API, the site from the request.
						$uid = (int) $info['user_id'];
						$site = $this->clean_site($this->post_array('site'), $uid);
						$a = $this->accounts($uid, $this->clean_user($api->fs_api(''), $uid), $site);
						unset($a['admin_notices'][$this->config->slug]['activation_pending']);
					} elseif ($notice && isset($info['pending_activation'])) {
						$a['admin_notices'][$this->config->slug] = $this->clean_notice($notice);
					}
					unset($a['plugin_data'][$this->config->slug]['is_anonymous']);
				}

				update_option(self::ACCOUNTS_KEY, $a, false);
				// Only what the opt-in screen needs to move on. The stored accounts hold the sites' and
				// users' secret keys (of every plugin using this SDK), so they never go to the browser.
				wp_send_json_success([
					'config' => ['menu' => ['first-path' => (string) (((array) ($this->config->menu ?? []))['first-path'] ?? '')]],
					'admin_url' => admin_url(),
				]);
			} catch (\Throwable $e) {
				wp_send_json_error(esc_html($e->getMessage()));
			}
		}

		public function ajax_fetch_info(): void
		{
			$this->verify_ajax();

			if ($this->post_field('thread') === 'permission_update') {
				$api = new Freemius_Lite();
				$result = $api->permission_update(
					$this->accounts(),
					$this->config,
					['permissions' => $this->post_field('permissions'), 'is_enabled' => $this->post_field('is_enabled') === 'true']
				);
				// Invalidate cache — permission_update writes to DB directly.
				$this->cached_accounts = null;
				if (is_array($result) && !$result['success']) {
					wp_send_json_error(esc_html($result['message']));
				}
			}

			// Only the settings the scripts read: the config also holds the secret key and the
			// plugin file's server path.
			$public = array_intersect_key((array) $this->config, array_flip(['id', 'slug', 'public_key', 'menu', 'icon']));
			wp_send_json_success(wp_parse_args($this->extended_config(), $public));
		}

		/* ----- UI rendering ----- */

		public function opt_in_link(array $links): array
		{
			$tracking = $this->all_tracking_allowed();
			$this->marketing = (bool) $tracking;

			// Only enable the modal (via slug class) when the user has truly
			// opted in and has real install data.  If they skipped or never
			// completed opt-in, let the link navigate to the full opt-in page.
			$has_install = $this->has_install_data();
			$cls = 'optInBtn' . ($has_install && null !== $tracking ? ' ' . $this->config->slug : '');

			$url = admin_url('admin.php?page=' . $this->page_slug());
			// Plain strings, like the rest of the opt-in UI: this file ships inside many plugins, and a
			// text domain of its own would not match the plugin that bundles it.
			$label = $this->marketing ? esc_html('Opt Out') : esc_html('Opt In');
			$status = $this->marketing ? 'agree' : 'not-allowed';
			array_unshift($links, sprintf(
				'<a href="%s" class="%s" id="%sOptInBtn" data-status="%s">%s</a>',
				esc_url($url),
				esc_attr($cls),
				esc_attr($this->prefix),
				esc_attr($status),
				$label
			));
			return $links;
		}

		public function menu(): void
		{
			// No parent: a hidden page (hook admin_page_{folder}-opt-in) that no other plugin's menu can take over
			$hook = add_submenu_page('', $this->plugin_name, $this->plugin_name, 'manage_options', $this->page_slug(), [$this, 'form']);

			if ($hook) {
				// A hidden page has no menu entry to take its title from: without one, admin-header.php passes null to strip_tags()
				add_action('load-' . $hook, function (): void {
					global $title;
					$title = $this->plugin_name; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				});
			}
		}

		public function form(): void
		{
			update_option("{$this->prefix}-redirect", true, true);
			$a = $this->accounts();
			update_option(self::ACCOUNTS_KEY, $a, false);
			printf(
				'<div data-nonce="%s" data-plugin-id="%s" data-slug="%s" id="%sOptInForm"></div>',
				esc_attr(wp_create_nonce(self::NONCE . '_' . $this->config->id)),
				esc_attr($this->config->id),
				esc_attr($this->config->slug),
				esc_attr($this->prefix)
			);
		}

		public function modal(): void
		{
			$s = get_current_screen();
			if (!$s || 'plugins' !== $s->base || !$this->has_install_data()) {
				return;
			}
			printf(
				'<div id="%sOptInModal" data-slug="%s" data-nonce="%s" data-plugin-id="%s"></div>',
				esc_attr($this->prefix),
				esc_attr($this->config->slug),
				esc_attr(wp_create_nonce(self::NONCE . '_' . $this->config->id)),
				esc_attr($this->config->id)
			);
		}

		/* ----- redirect ----- */

		/**
		 * Shows the opt-in screen once, right after the plugin is activated on its own.
		 * Never after a bulk or network activation, and never on AJAX requests.
		 */
		public function maybe_redirect(): void
		{
			$transient = "{$this->prefix}-activation-redirect";
			if (!get_transient($transient)) {
				return;
			}
			if (wp_doing_ajax() || wp_doing_cron() || !current_user_can('activate_plugins')) {
				return;
			}
			delete_transient($transient);
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks how the plugin was activated.
			if (is_network_admin() || isset($_GET['activate-multi']) || get_option("{$this->prefix}-redirect", false)) {
				return;
			}
			update_option("{$this->prefix}-redirect", true, true);
			if (wp_safe_redirect(admin_url('admin.php?page=' . $this->page_slug()))) {
				exit;
			}
		}

		/* ----- enqueue ----- */

		/**
		 * Loads the SDK scripts only where they are used: the notice script while an opt-in waits for
		 * email confirmation, the opt-in script on this plugin's opt-in screen, and on the Plugins
		 * screen only after an opt-in (for the permissions modal).
		 *
		 * The handles carry the SDK version, so a plugin bundling another copy of the SDK keeps its own
		 * scripts. Each inline call picks up the handler its own script has just defined.
		 */
		public function enqueue(string $hook): void
		{
			$url = plugin_dir_url(__DIR__);
			$ver = BPluginsFSLite::VERSION;

			if ($this->has_pending_notice() && current_user_can('manage_options')) {
				$handle = 'fs-lite-admin-notice-' . $ver;
				wp_enqueue_script($handle, $url . 'build/admin-notice.js', ['react', 'react-dom', 'wp-util'], $ver, true);
				wp_add_inline_script($handle, $this->handler_call('fsLiteNoticeHandler'));
			}

			$page = 'admin_page_' . $this->page_slug();
			if ($page !== $hook && !('plugins.php' === $hook && $this->has_install_data())) {
				return;
			}
			$handle = 'fs-lite-opt-in-' . $ver;
			wp_enqueue_script($handle, $url . 'build/opt-in-form.js', ['react', 'react-dom', 'wp-util'], $ver, true);
			wp_add_inline_script($handle, $this->handler_call('fsLiteOptInHandler'));
			wp_enqueue_style($handle, $url . 'build/opt-in-form.css', ['dashicons'], $ver);
			wp_enqueue_style($handle . '-extra', $url . 'build/style-opt-in-form.css', [], $ver);
		}

		/**
		 * Inline script that runs the given handler for this plugin once the page has loaded.
		 */
		private function handler_call(string $handler): string
		{
			return sprintf(
				'(function(h,p){if(typeof h==="function"){document.addEventListener("DOMContentLoaded",function(){h(p);});}})(window.%s,%s);',
				$handler,
				wp_json_encode($this->prefix)
			);
		}

		/* ----- lifecycle hooks (only fire after explicit opt-in) ----- */

		/**
		 * Makes WordPress fire `uninstall_{plugin}` when the plugin is deleted, so the SDK can remove its
		 * data then (BPluginsFSLite::on_uninstall()). Not for a plugin with an uninstall.php: WordPress runs
		 * that file instead, and the plugin calls fs_lite_uninstall() there. A callback the plugin or the
		 * full Freemius SDK registered is kept. The stored callback is a core function, so deleting the
		 * plugin works whichever copy of this SDK is loaded then.
		 */
		public function register_uninstall(): void
		{
			if (file_exists(dirname($this->plugin_file) . '/uninstall.php')) {
				return;
			}
			$callbacks = (array) get_option('uninstall_plugins', []);
			if (empty($callbacks[$this->base_name])) {
				register_uninstall_hook($this->plugin_file, '__return_true');
			}
		}

		public function on_activate(): void
		{
			$this->register_uninstall();

			// Ask for the opt-in once, on the next admin page (see maybe_redirect()). Not a remote call.
			if (!get_option("{$this->prefix}-redirect", false)) {
				set_transient("{$this->prefix}-activation-redirect", 1, MINUTE_IN_SECONDS);
			}

			// Double-guard: no remote calls without explicit consent.
			if (!$this->has_opted_in()) {
				return;
			}
			if ('' === $this->version) {
				$this->init(); // The plugin is loaded during activation, after `init` has already run.
			}
			$api = $this->event_api(true);
			if ($api) {
				$api->plugin_activated('', $this->anonymous_id(), $this->version);
			}
		}

		public function on_deactivate(): void
		{
			// Double-guard: no remote calls without explicit consent.
			if (!$this->has_opted_in()) {
				return;
			}
			$api = $this->event_api();
			if (!$api) {
				return;
			}
			$api->plugin_deactivated('?' . http_build_query(['sdk_ver' => self::FS_VERSION, 'url' => site_url()]), $this->anonymous_id());
		}

		/* ===== private helpers ===== */

		private function verify_ajax(): void
		{
			if (!wp_verify_nonce($this->post_field('nonce'), self::NONCE . '_' . $this->config->id) || !current_user_can('manage_options')) {
				wp_send_json_error('Unauthorized', 403);
			}
		}

		/*
		 * The two readers below only run inside the AJAX handlers, each of which calls verify_ajax()
		 * (nonce + manage_options) first; verify_ajax() itself reads the nonce through post_field().
		 */

		private function post_field(string $k, string $d = ''): string
		{
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in verify_ajax().
			return isset($_POST[$k]) ? sanitize_text_field(wp_unslash($_POST[$k])) : $d;
		}

		private function post_array(string $k): array
		{
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in verify_ajax().
			return (isset($_POST[$k]) && is_array($_POST[$k])) ? map_deep(wp_unslash($_POST[$k]), 'sanitize_text_field') : [];
		}

		/**
		 * Checks the shape of the Freemius ids and keys in the return URL before anything is stored.
		 */
		private function valid_keys(array $info): bool
		{
			$id = static function ($v): bool {
				return '' === (string) $v || ctype_digit((string) $v);
			};
			$key = static function ($v, string $type): bool {
				// Freemius secret keys contain punctuation, so only the prefix and the absence of spaces are checked.
				return '' === (string) $v || 1 === preg_match('/^' . $type . '_\S+$/', (string) $v);
			};
			return $id($info['user_id'] ?? '') && $id($info['install_id'] ?? '')
				&& $key($info['user_public_key'] ?? '', 'pk') && $key($info['user_secret_key'] ?? '', 'sk')
				&& $key($info['install_public_key'] ?? '', 'pk') && $key($info['install_secret_key'] ?? '', 'sk');
		}

		/** A Freemius id as an integer, or 0 when it is not one. */
		private function clean_id($v): int
		{
			return is_scalar($v) && ctype_digit((string) $v) ? (int) $v : 0;
		}

		/** A Freemius key ("pk" or "sk"), or '' when it does not look like one. */
		private function clean_key($v, string $type): string
		{
			$pattern = 'pk' === $type ? '/^pk_[A-Za-z0-9]+$/D' : '/^sk_\S+$/D';
			return is_string($v) && 1 === preg_match($pattern, $v) ? $v : '';
		}

		/**
		 * The user fields the SDK keeps, each checked. Anything else in the API's answer is dropped, and
		 * so are the details of a different user or of a failed request.
		 *
		 * @param mixed $response The API's answer: the user itself, or the user under `data`.
		 */
		private function clean_user($response, int $uid): array
		{
			$user = (array) $response;
			if (isset($user['data']) && (is_object($user['data']) || is_array($user['data']))) {
				$user = (array) $user['data'];
			}
			$clean = ['id' => $uid];
			if ($this->clean_id($user['id'] ?? '') !== $uid) {
				return $clean;
			}
			$email = is_string($user['email'] ?? null) ? sanitize_email($user['email']) : '';
			if (is_email($email)) {
				$clean['email'] = $email;
			}
			foreach (['first', 'last'] as $k) {
				if (is_string($user[$k] ?? null)) {
					$clean[$k] = sanitize_text_field($user[$k]);
				}
			}
			foreach (['public_key' => 'pk', 'secret_key' => 'sk'] as $k => $type) {
				$key = $this->clean_key($user[$k] ?? '', $type);
				if ('' !== $key) {
					$clean[$k] = $key;
				}
			}
			return $clean;
		}

		/**
		 * The install fields the SDK reads, each checked. Null when the id or a key is missing or
		 * malformed: such an install could not be used anyway.
		 */
		private function clean_site(array $site, int $uid): ?object
		{
			$id = $this->clean_id($site['install_id'] ?? ($site['id'] ?? ''));
			$public = $this->clean_key($site['public_key'] ?? '', 'pk');
			$secret = $this->clean_key($site['secret_key'] ?? '', 'sk');
			if (!$id || '' === $public || '' === $secret) {
				return null;
			}
			return (object) [
				'install_id' => $id,
				'id' => $id,
				'public_key' => $public,
				'secret_key' => $secret,
				'user_id' => $uid, // Lets fs_lite_uninstall() tell whether another plugin still uses this user.
			];
		}

		/** The "check your email" notice: its known text fields and flags only. */
		private function clean_notice(array $notice): array
		{
			$pending = is_array($notice['activation_pending'] ?? null) ? $notice['activation_pending'] : [];
			$text = static function (string $k) use ($pending): string {
				return is_string($pending[$k] ?? null) ? sanitize_text_field($pending[$k]) : '';
			};
			return [
				'activation_pending' => [
					'message' => str_replace(['{name}', '{email}'], [$this->plugin_name, wp_get_current_user()->user_email], $text('message')),
					'title' => $text('title'),
					'type' => sanitize_key($text('type')),
					'id' => 'activation_pending',
					'dismissible' => true,
					'sticky' => true,
				],
			];
		}

		/* ----- anonymous id ----- */

		public function anonymous_id(): string
		{
			$id = get_option('fs_lite_unique_id', '');
			if (empty($id) || !is_string($id)) {
				$key =preg_replace('#^https?://#', '', site_url());
				$auth = defined('SECURE_AUTH_KEY') && SECURE_AUTH_KEY && false === strpos(SECURE_AUTH_KEY, ' ') && SECURE_AUTH_KEY !== 'put your unique phrase here'
					? SECURE_AUTH_KEY : md5((string) microtime(true));
				$id = md5($key . $auth);
				update_option('fs_lite_unique_id', $id, true);
			}
			return $id;
		}

		/* ----- account data ----- */

		public function get_data(string $type = 'sites')
		{
			return $this->accounts()[$type][$this->config->slug] ?? false;
		}

		public function update_store(string $key, $value): void
		{
			$a = $this->accounts();
			$a[$key][$this->config->slug] = $value;
			update_option(self::ACCOUNTS_KEY, $a, false);
			$this->cached_accounts = null;
		}

		public function accounts(?int $uid = null, array $udata = [], ?object $site = null): array
		{
			if (null === $uid && null === $site && null !== $this->cached_accounts) {
				$a = $this->cached_accounts;
			} else {
				$a = get_option(self::ACCOUNTS_KEY, []);
				if (!is_array($a)) {
					$a = [];
				}
				foreach (['plugin_data', 'users', 'sites'] as $k) {
					$a[$k] = $a[$k] ?? [];
				}
			}
			if (!$this->path) {
				return $a;
			}
			$slug = $this->config->slug;
			if (!isset($a['plugin_data'][$slug]) || $uid) {
				$has = null !== $uid;
				$a['plugin_data'][$slug] = [
					'plugin_main_file' => (object) ['path' => $this->path],
					'is_diagnostic_tracking_allowed' => $has,
					// The SDK never sends the list of installed plugins and themes, and the opt-in sends 0.
					'is_extensions_tracking_allowed' => false,
					'is_user_tracking_allowed' => $has,
					'is_site_tracking_allowed' => $has,
					'is_events_tracking_allowed' => $has,
				];
			}
			if ($uid) {
				$a['users'][$uid] = $udata;
			}
			if ($site) {
				$a['sites'][$slug] = $site;
			}
			$this->cached_accounts = $a;
			return $a;
		}

		/* ----- extended config for JS ----- */

		private function extended_config(): array
		{
			if (!$this->version) {
				return [];
			}
			global $wp_version;
			$u = wp_get_current_user();
			$type = $this->post_field('type', 'form');
			$pd = [];
			$site = [];

			if ('modal' === $type) {
				$a = get_option(self::ACCOUNTS_KEY, []);
				$pd = is_array($a) ? ($a['plugin_data'][$this->config->slug] ?? []) : [];
				if (is_array($a) && isset($a['sites'][$this->config->slug])) {
					$s = $a['sites'][$this->config->slug];
					$site = ['scope' => 'install', 'id' => $s->install_id ?? '', 'public_key' => $s->public_key ?? ''];
				}
			}

			return [
				'freemius_form_action' => 'https://wp.freemius.com/action/service/user/install/',
				'uid' => $this->anonymous_id(),
				'platform_version' => $wp_version,
				'programming_language_version' => phpversion(),
				'user_email' => $u->user_email,
				'plugin_version' => $this->version,
				'site_name' => get_bloginfo('name'),
				'admin_url' => admin_url(),
				// Freemius sends the admin back here; built from the registered page name, not the slug.
				'opt_in_url' => admin_url('admin.php?page=' . $this->page_slug()),
				'site_url' => site_url(),
				'language' => get_bloginfo('language'),
				'sdk_version' => Freemius_Lite::SDK_VERSION,
				'nonce' => wp_create_nonce($this->config->slug . '_activate_new'),
				'is_marketing_allowed' => $this->marketing,
				'user_first_name' => $u->user_firstname,
				'user_last_name' => $u->user_lastname,
				'plugin_name' => $this->plugin_name,
				'data' => $pd,
				'site' => $site,
			];
		}

		/* ----- consent & tracking checks ----- */

		/**
		 * Whether the user has explicitly opted in to site tracking.
		 * Returns true ONLY after the user submits the opt-in consent form.
		 * This is the primary gate for ALL remote API calls.
		 */
		private function has_opted_in(): bool
		{
			$a = $this->accounts();
			$pd = $a['plugin_data'][$this->config->slug] ?? [];

			// Tracking is OFF by default. Only enabled via explicit opt-in form.
			return !empty($pd['is_site_tracking_allowed']);
		}

		/**
		 * Whether there is a pending admin notice to display.
		 */
		private function has_pending_notice(): bool
		{
			$a = $this->accounts();
			return !empty($a['admin_notices'][$this->config->slug]['activation_pending']);
		}

		private function all_tracking_allowed(): ?bool
		{
			$a = $this->accounts();
			$pd = $a['plugin_data'][$this->config->slug] ?? null;
			if (!is_array($pd)) {
				return null;
			}
			$pd = (object) $pd;
			if (($pd->is_anonymous['is'] ?? false) || isset($a['admin_notices'][$this->config->slug]['activation_pending'])) {
				return null;
			}
			// Extensions tracking is not asked for (see accounts()), so it does not count here.
			return ($pd->is_user_tracking_allowed ?? false) && ($pd->is_site_tracking_allowed ?? false)
				&& ($pd->is_events_tracking_allowed ?? false);
		}

		/**
		 * Whether the plugin has real install data (keys from a completed opt-in).
		 * Returns false for users who skipped or never completed the opt-in flow.
		 */
		private function has_install_data(): bool
		{
			$site = $this->get_data();
			return is_object($site) && !empty($site->public_key) && !empty($site->secret_key);
		}

		/* ----- event api ----- */


		private function event_api(bool $active = false)
		{
			$site = $this->get_data();
			$pd = $this->get_data('plugin_data');
			if (!$site || !is_object($site) || $site instanceof \__PHP_Incomplete_Class) {
				return false;
			}
			$site->is_active = $active;
			$this->update_store('sites', $site);
			if (!is_array($pd) || empty($pd['is_site_tracking_allowed'])) {
				return false;
			}
			return new Freemius_Lite('install', (int) $site->id, $site->public_key, $site->secret_key);
		}
	}
} // end class_exists('FreemiusLiteAdmin')
