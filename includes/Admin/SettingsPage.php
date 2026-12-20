<?php

namespace TapLang\Admin;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;
use TapLang\Helpers\LanguageHelper;
use TapLang\Helpers\SecurityHelper;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

class SettingsPage {

	public const SLUG = 'taplang-settings';

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- tylko odczyt flag ustawianych przez options.php i nasze przekierowania
		$saved      = isset( $_GET['settings-updated'] );
		$error_code = sanitize_key( wp_unslash( $_GET['taplang_error'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Kody błędów z AdminController::redirect_to_settings( [ 'taplang_error' => … ] ).
		$errors = [
			'cannot_remove_default' => __( 'The default language cannot be removed. Set another language as the default first.', 'taplang' ),
		];
		?>
		<div class="wrap taplang-settings">
			<h1><?php esc_html_e( 'TapLang – Settings', 'taplang' ); ?></h1>

			<?php if ( isset( $errors[ $error_code ] ) ) : ?>
				<div class="notice notice-error is-dismissible">
					<p><?php echo esc_html( $errors[ $error_code ] ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved.', 'taplang' ); ?></p>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Active languages', 'taplang' ); ?></h2>
			<?php $this->render_languages_section(); ?>

			<h2><?php esc_html_e( 'Logo per language', 'taplang' ); ?></h2>
			<?php $this->render_logos_section(); ?>

			<h2><?php esc_html_e( 'API usage', 'taplang' ); ?></h2>
			<?php $this->render_usage_section(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'taplang_options' ); ?>

				<h2><?php esc_html_e( 'Translation API', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Provider', 'taplang' ); ?></th>
						<td>
							<select name="taplang_provider">
								<option value="mymemory" <?php selected( get_option( 'taplang_provider' ), 'mymemory' ); ?>>
									MyMemory (<?php esc_html_e( 'free', 'taplang' ); ?>)
								</option>
								<option value="manual" <?php selected( get_option( 'taplang_provider' ), 'manual' ); ?>>
									<?php esc_html_e( 'Manual (no API)', 'taplang' ); ?>
								</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'MyMemory email', 'taplang' ); ?></th>
						<td>
							<input type="email" name="taplang_mymemory_email" class="regular-text"
								value="<?php echo esc_attr( (string) get_option( 'taplang_mymemory_email', '' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Raises the daily limit from 100 to 1000 requests.', 'taplang' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'URL structure', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'URL type', 'taplang' ); ?></th>
						<td>
							<?php
							$url_structure = (string) get_option( 'taplang_url_structure', 'directory' );
							$options       = [
								'directory'  => __( 'Subdirectory (example.com/en/page/)', 'taplang' ),
								'subdomain'  => __( 'Subdomain (en.example.com/page/) – requires DNS', 'taplang' ),
								'parameter'  => __( 'URL parameter (?lang=en)', 'taplang' ),
							];
							foreach ( $options as $val => $label ) : ?>
								<label>
									<input type="radio" name="taplang_url_structure"
										value="<?php echo esc_attr( $val ); ?>"
										<?php checked( $url_structure, $val ); ?>>
									<?php echo esc_html( $label ); ?>
								</label><br>
							<?php endforeach; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Visitor language detection', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto-detection', 'taplang' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="taplang_auto_detect" value="1"
									<?php checked( get_option( 'taplang_auto_detect' ), 1 ); ?>>
								<?php esc_html_e( 'On first visit, redirect the guest to their browser language (Accept-Language)', 'taplang' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'The choice is remembered in a cookie, so detection runs only once per guest. Editors and administrators are not redirected.', 'taplang' ); ?>
								<br>
								<?php esc_html_e( 'Note: with full-page caching (HTML served bypassing PHP), the redirect may not work on the first visit — exclude the homepage from cache or configure the redirect at the server level.', 'taplang' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Remember choice for', 'taplang' ); ?></th>
						<td>
							<input type="number" min="1" name="taplang_auto_detect_cookie_days" class="small-text"
								value="<?php echo esc_attr( (string) get_option( 'taplang_auto_detect_cookie_days', 30 ) ); ?>">
							<?php esc_html_e( 'days', 'taplang' ); ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'String translations', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'String discovery', 'taplang' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="taplang_strings_discovery" value="1"
									<?php checked( get_option( 'taplang_strings_discovery' ), 1 ); ?>>
								<?php esc_html_e( 'Collect texts encountered while the site is running', 'taplang' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Catches texts that a file scan won\'t find (e.g. assembled dynamically). Enable while clicking through the site and turn off afterwards — while enabled, every request writes something to the database.', 'taplang' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Enabled content types', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Content types', 'taplang' ); ?></th>
						<td>
							<?php
							$all_post_types = get_post_types( [ 'public' => true ], 'objects' );
							unset( $all_post_types['attachment'] );
							$enabled_post_types = array_keys( LanguageHelper::get_enabled_post_types() );
							$stored_post_types  = get_option( 'taplang_enabled_post_types', null );
							foreach ( $all_post_types as $slug => $pt ) :
								if ( LanguageHelper::is_inplace_post_type( $slug ) ) :
									// Wyłączony checkbox nie jest wysyłany — ukryte pole zachowuje zapisany stan
									// na wypadek, gdyby integracja (i tryb „w miejscu”) została wyłączona.
									if ( ! is_array( $stored_post_types ) || in_array( $slug, $stored_post_types, true ) ) :
										?>
										<input type="hidden" name="taplang_enabled_post_types[]" value="<?php echo esc_attr( $slug ); ?>">
									<?php endif; ?>
									<label style="display:block;margin-bottom:4px;">
										<input type="checkbox" disabled>
										<?php echo esc_html( $pt->labels->name ); ?>
										<code><?php echo esc_html( $slug ); ?></code>
										<span class="description"><?php esc_html_e( '— translated in place (no copies), managed by its integration', 'taplang' ); ?></span>
									</label>
									<?php
									continue;
								endif;
								?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="taplang_enabled_post_types[]"
										value="<?php echo esc_attr( $slug ); ?>"
										<?php checked( in_array( $slug, $enabled_post_types, true ) ); ?>>
									<?php echo esc_html( $pt->labels->name ); ?>
									<code><?php echo esc_html( $slug ); ?></code>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Unchecked types will not get a translations column, meta boxes, or bulk actions.', 'taplang' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Language switcher', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Switcher appearance', 'taplang' ); ?></th>
						<td>
							<?php
							$switcher_style  = (string) get_option( 'taplang_switcher_style', 'theme' );
							$style_options   = [
								'theme'  => __( 'Match theme (recommended) – no plugin CSS', 'taplang' ),
								'plugin' => __( 'Default plugin style – custom CSS', 'taplang' ),
							];
							foreach ( $style_options as $val => $label ) : ?>
								<label>
									<input type="radio" name="taplang_switcher_style"
										value="<?php echo esc_attr( $val ); ?>"
										<?php checked( $switcher_style, $val ); ?>>
									<?php echo esc_html( $label ); ?>
								</label><br>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Flags', 'taplang' ); ?></th>
						<td>
							<?php
							$show_flags   = (string) get_option( 'taplang_switcher_show_flags', 'flag_name' );
							$flag_options = [
								'flag_name' => __( 'Flag and language name', 'taplang' ),
								'flag_code' => __( 'Flag and code (PL, EN…)', 'taplang' ),
								'flag'      => __( 'Flag only', 'taplang' ),
								'none'      => __( 'No flags', 'taplang' ),
							];
							foreach ( $flag_options as $val => $label ) : ?>
								<label>
									<input type="radio" name="taplang_switcher_show_flags"
										value="<?php echo esc_attr( $val ); ?>"
										<?php checked( $show_flags, $val ); ?>>
									<?php if ( 'none' !== $val ) : ?>
										<?php echo wp_kses( Language::get_flag_img( 'pl', 'width:20px;height:15px;' ), SecurityHelper::flag_allowed_html() ); ?>
									<?php endif; ?>
									<?php echo esc_html( $label ); ?>
								</label><br>
							<?php endforeach; ?>
							<p class="description">
								<?php esc_html_e( 'Flags are bundled with the plugin (SVG) — the site does not query any external server. The shortcode can override this with the show_flags attribute.', 'taplang' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<div class="taplang-shortcode-info">
					<p><?php esc_html_e( 'Insert the language switcher on any page or in a widget:', 'taplang' ); ?></p>
					<table class="widefat" style="max-width:600px;">
						<thead><tr>
							<th><?php esc_html_e( 'Shortcode', 'taplang' ); ?></th>
							<th><?php esc_html_e( 'Description', 'taplang' ); ?></th>
						</tr></thead>
						<tbody>
							<tr>
								<td><code>[taplang_switcher]</code></td>
								<td><?php esc_html_e( 'Basic switcher (list)', 'taplang' ); ?></td>
							</tr>
							<tr>
								<td><code>[taplang_switcher show_names="yes" show_flags="yes"]</code></td>
								<td><?php esc_html_e( 'With language names and flags', 'taplang' ); ?></td>
							</tr>
							<tr>
								<td><code>[taplang_switcher style="dropdown"]</code></td>
								<td><?php esc_html_e( 'As a dropdown list', 'taplang' ); ?></td>
							</tr>
						</tbody>
					</table>
					<?php if ( wp_is_block_theme() ) : ?>
						<p class="description" style="margin-top:8px;">
							<?php esc_html_e( 'Your theme is a block theme, so it has no Appearance → Menus screen and the menu integration does not apply. Add the "Language Switcher" block in Appearance → Editor → Patterns → Header instead: on its own, or inside the Navigation block, where the languages look like the theme\'s menu items (a list or a submenu).', 'taplang' ); ?>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top:8px;">
							<?php esc_html_e( 'You can also add the switcher to a navigation menu: Appearance → Menus → "TapLang Switcher" section. There the switcher always looks like the theme\'s native dropdown submenu, regardless of the "Switcher appearance" setting above (that setting only applies to the shortcode).', 'taplang' ); ?>
						</p>
					<?php endif; ?>
					<?php if ( \TapLang\Integrations\Elementor\ElementorFieldProvider::is_elementor_loaded() ) : ?>
						<p class="description" style="margin-top:8px;">
							<?php esc_html_e( 'In Elementor, use the "Language Switcher" widget — also in a header built with the Theme Builder. Its look is set in the widget\'s Style tab.', 'taplang' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<h2><?php esc_html_e( 'Uninstalling the plugin', 'taplang' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Data on uninstall', 'taplang' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="taplang_remove_data_on_uninstall" value="1"
									<?php checked( get_option( 'taplang_remove_data_on_uninstall' ), 1 ); ?>>
								<?php esc_html_e( 'Remove all TapLang settings and data when the plugin is uninstalled', 'taplang' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'By default, uninstalling the plugin keeps your configured languages and settings (e.g. in case you reinstall it). Check this to permanently delete all TapLang data from the database when the plugin is uninstalled.', 'taplang' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'taplang' ) ); ?>
			</form>
		</div>
		<?php
	}

	private function render_logos_section(): void {
		$languages = $this->language_manager->get_languages();
		$logos     = \TapLang\Frontend\LanguageLogos::get_all();
		$fallback  = (int) get_theme_mod( 'custom_logo' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taplang-logos">
			<?php wp_nonce_field( 'taplang_save_logos' ); ?>
			<input type="hidden" name="action" value="taplang_save_logos">

			<p class="description">
				<?php esc_html_e( 'A language without its own logo uses the logo set in the theme. Works for themes using the_custom_logo().', 'taplang' ); ?>
			</p>

			<table class="wp-list-table widefat striped" style="max-width:700px;">
				<tbody>
					<?php foreach ( $languages as $code => $language ) :
						$logo_id  = $logos[ $code ] ?? 0;
						$shown_id = $logo_id ?: $fallback;
						$src      = $shown_id ? wp_get_attachment_image_url( $shown_id, 'medium' ) : '';
						?>
						<tr class="taplang-logo-row" data-lang="<?php echo esc_attr( $code ); ?>">
							<td style="width:180px;">
								<?php echo wp_kses( Language::get_flag_img( (string) $code ), SecurityHelper::flag_allowed_html() ); ?>
								<?php echo esc_html( $language->native_name ); ?>
							</td>
							<td>
								<img class="taplang-logo-row__preview" src="<?php echo esc_url( $src ); ?>"
									alt="" style="max-height:48px;width:auto;<?php echo $src ? '' : 'display:none;'; ?>">
								<span class="taplang-logo-row__inherited description"
									style="<?php echo $logo_id ? 'display:none;' : ''; ?>">
									<?php esc_html_e( '(theme logo)', 'taplang' ); ?>
								</span>
							</td>
							<td style="width:220px;text-align:right;">
								<input type="hidden" class="taplang-logo-row__input"
									name="taplang_logos[<?php echo esc_attr( $code ); ?>]"
									value="<?php echo esc_attr( (string) $logo_id ); ?>">
								<button type="button" class="button button-small taplang-logo-select">
									<?php esc_html_e( 'Choose', 'taplang' ); ?>
								</button>
								<button type="button" class="button button-small taplang-logo-clear"
									<?php disabled( ! $logo_id ); ?>>
									<?php esc_html_e( 'Remove', 'taplang' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php submit_button( __( 'Save logos', 'taplang' ), 'secondary' ); ?>
		</form>
		<?php
	}

	private function render_usage_section(): void {
		$usage_today = UsageTracker::get_usage();
		$usage_limit = UsageTracker::get_limit();
		$pct         = UsageTracker::get_percent();
		?>
		<div class="taplang-usage-bar" style="max-width:400px;margin-bottom:20px;">
			<div style="display:flex;justify-content:space-between;font-size:12px;color:#757575;margin-bottom:4px;">
				<span><?php esc_html_e( 'MyMemory API today:', 'taplang' ); ?></span>
				<span><?php echo esc_html( $usage_today . ' / ' . $usage_limit ); ?></span>
			</div>
			<div style="background:#f0f0f1;border-radius:2px;height:6px;">
				<div style="height:100%;border-radius:2px;width:<?php echo esc_attr( (string) $pct ); ?>%;background:<?php echo $pct >= 80 ? '#d63638' : '#2271b1'; ?>;"></div>
			</div>
			<p class="description" style="margin-top:6px;">
				<?php
				echo get_option( 'taplang_mymemory_email' )
					? esc_html__( 'Limit raised to 1000/day thanks to the provided email.', 'taplang' )
					: esc_html__( 'Enter your MyMemory email below to raise the limit to 1000/day.', 'taplang' );
				?>
			</p>
		</div>
		<?php
	}

	private function render_languages_section(): void {
		$languages  = $this->language_manager->get_languages();
		$default    = (string) get_option( 'taplang_default_language', '' );
		$predefined = Language::get_predefined();
		?>
		<div class="taplang-languages-list">
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Language', 'taplang' ); ?></th>
						<th><?php esc_html_e( 'Code', 'taplang' ); ?></th>
						<th><?php esc_html_e( 'URL slug', 'taplang' ); ?></th>
						<th><?php esc_html_e( 'Default', 'taplang' ); ?></th>
						<th><?php esc_html_e( 'Public', 'taplang' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'taplang' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $languages as $code => $language ) : ?>
						<tr>
							<td><?php echo wp_kses( Language::get_flag_img( $code ), SecurityHelper::flag_allowed_html() ); ?> <?php echo esc_html( $language->native_name ); ?></td>
							<td><code><?php echo esc_html( $code ); ?></code></td>
							<td><code><?php echo esc_html( $language->url_slug ); ?></code></td>
							<td>
								<?php if ( $code === $default ) : ?>
									<span class="dashicons dashicons-yes-alt" title="<?php esc_attr_e( 'Default language', 'taplang' ); ?>"></span>
								<?php else : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=taplang_set_default_language&lang=' . rawurlencode( $code ) ), 'taplang_set_default' ) ); ?>"
										class="button button-small"
										onclick="return confirm('<?php esc_attr_e( 'Set this language as default? Existing entries will keep their language assignment — only which language is unprefixed in URLs and is the source of translations will change.', 'taplang' ); ?>')">
										<?php esc_html_e( 'Set as default', 'taplang' ); ?>
									</a>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $code === $default ) : ?>
									<em style="color:#999;font-size:12px;"><?php esc_html_e( 'always visible', 'taplang' ); ?></em>
								<?php elseif ( $language->is_public ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=taplang_toggle_language_public&lang=' . rawurlencode( $code ) ), 'taplang_toggle_public' ) ); ?>"
										class="button button-small">
										<span class="dashicons dashicons-visibility" style="vertical-align:text-bottom;"></span>
										<?php esc_html_e( 'Visible – turn off', 'taplang' ); ?>
									</a>
								<?php else : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=taplang_toggle_language_public&lang=' . rawurlencode( $code ) ), 'taplang_toggle_public' ) ); ?>"
										class="button button-small">
										<span class="dashicons dashicons-hidden" style="vertical-align:text-bottom;"></span>
										<?php esc_html_e( 'Hidden – turn on', 'taplang' ); ?>
									</a>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $code === $default ) : ?>
									<em style="color:#999;font-size:12px;"><?php esc_html_e( 'Site language – cannot be removed', 'taplang' ); ?></em>
								<?php else : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=taplang_remove_language&lang=' . rawurlencode( $code ) ), 'taplang_remove_lang' ) ); ?>"
										class="button button-small button-link-delete"
										onclick="return confirm('<?php esc_attr_e( 'Remove this language? Posts will not be deleted, but the language will disappear from the plugin. If you only want to temporarily hide it from visitors, use the switch in the "Public" column instead.', 'taplang' ); ?>')">
										<?php esc_html_e( 'Remove', 'taplang' ); ?>
									</a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="description">
				<?php esc_html_e( 'A hidden language disappears from the switcher, the menu, and hreflang tags, and its URLs return 404 for visitors. Logged-in editors still see it and can translate content in the background.', 'taplang' ); ?>
			</p>

			<h3><?php esc_html_e( 'Add a language', 'taplang' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'taplang_add_language', 'taplang_add_lang_nonce' ); ?>
				<input type="hidden" name="action" value="taplang_add_language">
				<select name="new_language_code">
					<option value=""><?php esc_html_e( '— choose —', 'taplang' ); ?></option>
					<?php foreach ( $predefined as $code => $lang ) :
						if ( isset( $languages[ $code ] ) ) continue;
						?>
						<option value="<?php echo esc_attr( $code ); ?>">
							<?php echo esc_html( $lang['native_name'] . ' (' . $lang['name'] . ')' ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-secondary">
					<?php esc_html_e( 'Add language', 'taplang' ); ?>
				</button>
			</form>
		</div>
		<?php
	}
}
