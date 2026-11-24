<?php
/**
 * Settings tab.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings sections, form rendering and saving.
 */
class SellAI_Svc_Admin_Settings {

	const NONCE = 'sellai_svc_save_settings';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_sellai_svc_save_settings', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_sellai_svc_forget_key', array( __CLASS__, 'forget_key' ) );
		add_action( 'wp_ajax_sellai_svc_test_key', array( __CLASS__, 'test_key' ) );
	}

	/**
	 * Sections shown as sub-links.
	 */
	public static function sections(): array {
		$sections = array(
			'general'   => __( 'AI connection', 'sell-ai-services' ),
			'assistant' => __( 'Assistant', 'sell-ai-services' ),
			'widget'    => __( 'Chat window', 'sell-ai-services' ),
			'enquiries' => __( 'Enquiries', 'sell-ai-services' ),
			'limits'    => __( 'Limits and data', 'sell-ai-services' ),
		);
		return (array) apply_filters( 'sellai_svc_settings_sections', $sections );
	}

	/**
	 * Labels and help texts of the fields.
	 */
	private static function fields(): array {
		/**
		 * Filters the labels and help texts of the settings fields (the Pro add-on adds its own).
		 *
		 * @param array $fields key => [ label, help ].
		 */
		return (array) apply_filters( 'sellai_svc_settings_fields', self::base_fields() );
	}

	/**
	 * Labels and help texts of the free plugin's fields.
	 */
	private static function base_fields(): array {
		return array(
			'enabled'            => array( __( 'Chat enabled', 'sell-ai-services' ), __( 'Show the chat on the website.', 'sell-ai-services' ) ),
			'ai_provider'        => array( __( 'AI provider', 'sell-ai-services' ), self::provider_help() ),
			'openai_api_key'     => array( __( 'OpenAI API key', 'sell-ai-services' ), __( 'Only for the OpenAI option. Create a key at platform.openai.com → API keys. OpenAI bills you directly for usage.', 'sell-ai-services' ) ),
			'openai_model'       => array( __( 'Model', 'sell-ai-services' ), __( 'Only for the OpenAI option. GPT-5 mini is fast and cheap and works well for most businesses.', 'sell-ai-services' ) ),
			'max_tokens'         => array( __( 'Max reply length (tokens)', 'sell-ai-services' ), __( 'About 600 is enough for a few sentences.', 'sell-ai-services' ) ),
			'temperature'        => array( __( 'Creativity', 'sell-ai-services' ), __( '0 = precise, 1 = more varied. Ignored by GPT-5 models.', 'sell-ai-services' ) ),
			'business_name'      => array( __( 'Business name', 'sell-ai-services' ), __( 'Empty = the site title.', 'sell-ai-services' ) ),
			'assistant_name'     => array( __( 'Assistant name', 'sell-ai-services' ), __( 'Optional, e.g. "Anna". Empty = no name.', 'sell-ai-services' ) ),
			'tone'               => array( __( 'Tone', 'sell-ai-services' ), '' ),
			'business_info'      => array( __( 'Additional information', 'sell-ai-services' ), __( 'Anything else the assistant may tell visitors that is not in Services, Business or the knowledge base. The assistant does not invent facts that are not in your data.', 'sell-ai-services' ) ),
			'address'            => array( __( 'Address', 'sell-ai-services' ), '' ),
			'service_area'       => array( __( 'Service area', 'sell-ai-services' ), __( 'For mobile services, e.g. "Warsaw and up to 30 km".', 'sell-ai-services' ) ),
			'phone'              => array( __( 'Phone', 'sell-ai-services' ), '' ),
			'email'              => array( __( 'E-mail', 'sell-ai-services' ), '' ),
			'hours'              => array( __( 'Opening hours', 'sell-ai-services' ), '' ),
			'hours_note'         => array( __( 'Note on opening hours', 'sell-ai-services' ), __( 'E.g. "Saturdays by appointment only" or "Closed 24-26 December".', 'sell-ai-services' ) ),
			'booking_url'        => array( __( 'Online booking link', 'sell-ai-services' ), __( 'Your booking system (Booksy, Calendly, Amelia, Bookly…). The assistant gives this link to visitors who want to book.', 'sell-ai-services' ) ),
			'contact_url'        => array( __( 'Contact page', 'sell-ai-services' ), '' ),
			'policies'           => array( __( 'Rules', 'sell-ai-services' ), __( 'Booking, cancellation, deposits, payment methods, warranty…', 'sell-ai-services' ) ),
			'enquiries_enabled'  => array( __( 'Enquiry form', 'sell-ai-services' ), __( 'The assistant offers a short form when a visitor wants to book, get a quote or be contacted.', 'sell-ai-services' ) ),
			'enquiry_open'       => array( __( 'How the form opens', 'sell-ai-services' ), __( 'With a button, the visitor decides when to leave their details.', 'sell-ai-services' ) ),
			'notify_email'       => array( __( 'Send enquiries to', 'sell-ai-services' ), __( 'Empty = the site admin e-mail.', 'sell-ai-services' ) ),
			'confirm_message'    => array( __( 'Confirmation in the chat', 'sell-ai-services' ), __( 'Empty = "Thank you! We have received your enquiry and will contact you soon."', 'sell-ai-services' ) ),
			'privacy_url'        => array( __( 'Privacy policy link', 'sell-ai-services' ), __( 'Shown next to the consent checkbox. Empty = the privacy policy page set in Settings → Privacy.', 'sell-ai-services' ) ),
			'customer_email'     => array( __( 'Confirmation e-mail', 'sell-ai-services' ), __( 'Also send a confirmation e-mail to the visitor (when they gave an e-mail address).', 'sell-ai-services' ) ),
			'customer_subject'   => array( __( 'Confirmation subject', 'sell-ai-services' ), __( 'Empty = "We have received your enquiry".', 'sell-ai-services' ) ),
			'customer_body'      => array( __( 'Confirmation text', 'sell-ai-services' ), __( 'Empty = a short default text. You can use {name} and {business}.', 'sell-ai-services' ) ),
			'instructions'       => array( __( 'Extra instructions', 'sell-ai-services' ), __( 'Optional, e.g. "Always suggest a free consultation first."', 'sell-ai-services' ) ),
			'title'              => array( __( 'Chat title', 'sell-ai-services' ), __( 'Empty = the business name.', 'sell-ai-services' ) ),
			'welcome'            => array( __( 'Welcome message', 'sell-ai-services' ), __( 'Empty = default greeting.', 'sell-ai-services' ) ),
			'quick_replies'      => array( __( 'Quick replies', 'sell-ai-services' ), __( 'One per line, up to 4. Shown as buttons under the welcome message.', 'sell-ai-services' ) ),
			'style'              => array( __( 'Style', 'sell-ai-services' ), __( 'All styles use your colour.', 'sell-ai-services' ) ),
			'accent_color'       => array( __( 'Colour', 'sell-ai-services' ), '' ),
			'position'           => array( __( 'Position', 'sell-ai-services' ), '' ),
			'show_on'            => array( __( 'Show the chat', 'sell-ai-services' ), '' ),
			'msg_limit_session'  => array( __( 'Messages per conversation', 'sell-ai-services' ), __( '0 = no limit.', 'sell-ai-services' ) ),
			'msg_limit_hour'     => array( __( 'Messages per visitor per hour', 'sell-ai-services' ), __( 'Counted by IP address. 0 = no limit.', 'sell-ai-services' ) ),
			'daily_api_limit'    => array( __( 'AI replies per day (whole site)', 'sell-ai-services' ), __( 'Protects your AI budget. 0 = no limit.', 'sell-ai-services' ) ),
			'history_turns'      => array( __( 'Conversation memory (exchanges)', 'sell-ai-services' ), __( 'How many previous questions and answers are sent with each message.', 'sell-ai-services' ) ),
			'log_retention_days' => array( __( 'Keep conversations for (days)', 'sell-ai-services' ), __( 'Older conversations are deleted automatically. 0 = keep forever.', 'sell-ai-services' ) ),
		);
	}

	/**
	 * Help text of the provider field: what the WordPress AI Client offers on this site.
	 */
	private static function provider_help(): string {
		if ( ! SellAI_Svc_AI::wp_client_available() ) {
			return __( 'WordPress AI needs WordPress 7.0 or later. Until then the assistant uses OpenAI with your key.', 'sell-ai-services' );
		}
		$status = SellAI_Svc_AI::wp_client_ready()
			? __( 'A text generation provider is set up in WordPress.', 'sell-ai-services' )
			: __( 'No provider is set up in WordPress yet (Settings → Connectors).', 'sell-ai-services' );
		return __( 'WordPress AI uses the provider set up in Settings → Connectors. Automatic: OpenAI when a key is saved below, otherwise WordPress AI.', 'sell-ai-services' ) . ' ' . $status . ' ' . __( 'With WordPress AI the reply appears at once instead of word by word.', 'sell-ai-services' );
	}

	/**
	 * Labels of select choices.
	 */
	private static function choices(): array {
		/**
		 * Filters the labels of select choices.
		 *
		 * @param array $choices key => [ value => label ].
		 */
		return (array) apply_filters( 'sellai_svc_settings_choices', self::base_choices() );
	}

	/**
	 * Labels of the free plugin's select choices.
	 */
	private static function base_choices(): array {
		return array(
			'ai_provider' => array(
				'auto'      => __( 'Automatic', 'sell-ai-services' ),
				'wordpress' => __( 'WordPress AI', 'sell-ai-services' ),
				'openai'    => __( 'OpenAI (your own API key)', 'sell-ai-services' ),
			),
			'tone'     => array(
				'friendly'     => __( 'Friendly', 'sell-ai-services' ),
				'professional' => __( 'Professional', 'sell-ai-services' ),
				'casual'       => __( 'Casual', 'sell-ai-services' ),
			),
			'style'    => array(
				'soft'    => __( 'Soft', 'sell-ai-services' ),
				'minimal' => __( 'Minimal', 'sell-ai-services' ),
				'bold'    => __( 'Bold', 'sell-ai-services' ),
			),
			'enquiry_open' => array(
				'button' => __( 'The assistant shows a "Leave your contact details" button (recommended)', 'sell-ai-services' ),
				'auto'   => __( 'The form opens by itself', 'sell-ai-services' ),
			),
			'position' => array(
				'right' => __( 'Bottom right', 'sell-ai-services' ),
				'left'  => __( 'Bottom left', 'sell-ai-services' ),
			),
			'show_on'  => array(
				'all'  => __( 'On all pages', 'sell-ai-services' ),
				'none' => __( 'Nowhere (testing)', 'sell-ai-services' ),
			),
		);
	}

	/**
	 * Current section.
	 */
	private static function current_section(): string {
		$sections = self::sections();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$s = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'general';
		return isset( $sections[ $s ] ) ? $s : 'general';
	}

	/**
	 * Output.
	 */
	public static function render(): void {
		$section  = self::current_section();
		$sections = self::sections();
		$schema   = SellAI_Svc_Settings::schema();
		?>
		<ul class="subsubsub">
			<?php
			$i = 0;
			foreach ( $sections as $slug => $label ) :
				++$i;
				?>
				<li><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'settings', array( 'section' => $slug ) ) ); ?>" class="<?php echo $slug === $section ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php echo $i < count( $sections ) ? ' |' : ''; ?></li>
			<?php endforeach; ?>
		</ul>
		<br class="clear">

		<?php if ( has_action( 'sellai_svc_settings_section_' . $section ) ) : ?>
			<?php do_action( 'sellai_svc_settings_section_' . $section ); ?>
		<?php elseif ( isset( $schema[ $section ] ) ) : ?>
			<?php self::render_form( $section, $sections[ $section ], 'settings' ); ?>
			<?php if ( 'general' === $section && SellAI_Svc_Settings::has_api_key() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-inline-form">
					<input type="hidden" name="action" value="sellai_svc_forget_key">
					<?php wp_nonce_field( 'sellai_svc_forget_key' ); ?>
					<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove the saved API key', 'sell-ai-services' ); ?></button>
				</form>
			<?php endif; ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Settings form of one section (also used by the Business tab).
	 *
	 * @param string $section Section slug.
	 * @param string $title   Card title.
	 * @param string $tab     Tab to return to after saving.
	 */
	public static function render_form( string $section, string $title, string $tab ): void {
		$schema = SellAI_Svc_Settings::schema();
		if ( ! isset( $schema[ $section ] ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-card">
			<input type="hidden" name="action" value="sellai_svc_save_settings">
			<input type="hidden" name="section" value="<?php echo esc_attr( $section ); ?>">
			<input type="hidden" name="return_tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php wp_nonce_field( self::NONCE ); ?>
			<h2><?php echo esc_html( $title ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				foreach ( $schema[ $section ] as $key => $def ) {
					self::row( $key, $def[0] );
				}
				?>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * One form row.
	 *
	 * @param string $key  Setting key.
	 * @param string $type Field type.
	 */
	private static function row( string $key, string $type ): void {
		$fields = self::fields();
		$label  = $fields[ $key ][0] ?? $key;
		$help   = $fields[ $key ][1] ?? '';
		$value  = SellAI_Svc_Settings::get( $key );
		$id     = 'sellai-svc-' . $key;
		$name   = 'sellai_svc[' . $key . ']';
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php
				if ( 'bool' === $type ) {
					printf( '<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s> %4$s</label>', esc_attr( $name ), esc_attr( $id ), checked( (int) $value, 1, false ), esc_html( $help ) );
					$help = '';
				} elseif ( 'style' === $key ) {
					echo '<fieldset class="sellai-svc-styles"><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
					foreach ( self::choices()['style'] as $choice => $choice_label ) {
						printf(
							'<label class="sellai-svc-style-option"><input type="radio" name="%1$s" value="%2$s" %3$s><img src="%4$s" alt="" width="190" height="250" loading="lazy"><span>%5$s</span></label>',
							esc_attr( $name ),
							esc_attr( $choice ),
							checked( (string) $value, $choice, false ),
							esc_url( SELLAI_SVC_URL . 'assets/img/style-' . $choice . '.png' ),
							esc_html( $choice_label )
						);
					}
					echo '</fieldset>';
				} elseif ( 'hours' === $type ) {
					self::hours_field( is_array( $value ) ? $value : array(), $name );
				} elseif ( 'email' === $type || 'url' === $type ) {
					printf( '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text">', 'email' === $type ? 'email' : 'url', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				} elseif ( 'secret' === $type ) {
					$saved = '' !== (string) $value;
					printf(
						'<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="off" placeholder="%3$s"> <button type="button" class="button" id="sellai-svc-test-key">%4$s</button> <span id="sellai-svc-test-result" class="sellai-svc-test-result" aria-live="polite"></span>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( $saved ? __( 'Saved (enter a new key to replace it)', 'sell-ai-services' ) : 'sk-...' ),
						esc_html__( 'Test connection', 'sell-ai-services' )
					);
				} elseif ( 'model' === $type ) {
					$models = SellAI_Svc_Settings::models();
					echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text" list="' . esc_attr( $id ) . '-list">';
					echo '<datalist id="' . esc_attr( $id ) . '-list">';
					foreach ( $models as $model_id => $model_label ) {
						echo '<option value="' . esc_attr( $model_id ) . '">' . esc_html( $model_label ) . '</option>';
					}
					echo '</datalist>';
				} elseif ( 'textarea' === $type ) {
					$rows = 'business_info' === $key ? 8 : 4;
					printf( '<textarea id="%1$s" name="%2$s" rows="%3$d" class="large-text">%4$s</textarea>', esc_attr( $id ), esc_attr( $name ), (int) $rows, esc_textarea( (string) $value ) );
				} elseif ( 'color' === $type ) {
					printf( '<input type="color" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				} elseif ( 0 === strpos( $type, 'select:' ) ) {
					$choices = self::choices()[ $key ] ?? array_combine( explode( '|', substr( $type, 7 ) ), explode( '|', substr( $type, 7 ) ) );
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
					foreach ( $choices as $choice => $choice_label ) {
						echo '<option value="' . esc_attr( $choice ) . '" ' . selected( (string) $value, (string) $choice, false ) . '>' . esc_html( $choice_label ) . '</option>';
					}
					echo '</select>';
				} elseif ( 'int' === $type || 'float' === $type ) {
					printf( '<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text" min="0" step="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), 'float' === $type ? '0.1' : '1' );
				} else {
					printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				}
				if ( '' !== $help ) {
					echo '<p class="description">' . esc_html( $help ) . '</p>';
				}
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Opening hours grid.
	 *
	 * @param array  $hours Stored hours.
	 * @param string $name  Field name.
	 */
	private static function hours_field( array $hours, string $name ): void {
		global $wp_locale;
		echo '<table class="sellai-svc-hours"><tbody>';
		for ( $d = 1; $d <= 7; $d++ ) {
			$day   = $hours[ $d ] ?? array( 'open' => 0, 'from' => '', 'to' => '' );
			$label = $wp_locale->get_weekday( $d % 7 );
			$base  = $name . '[' . $d . ']';
			printf(
				'<tr><th scope="row">%1$s</th><td><input type="hidden" name="%2$s[open]" value="0"><label><input type="checkbox" name="%2$s[open]" value="1" %3$s> %4$s</label></td><td><input type="time" name="%2$s[from]" value="%5$s" aria-label="%6$s"> – <input type="time" name="%2$s[to]" value="%7$s" aria-label="%8$s"></td></tr>',
				esc_html( $label ),
				esc_attr( $base ),
				checked( ! empty( $day['open'] ), true, false ),
				esc_html__( 'open', 'sell-ai-services' ),
				esc_attr( (string) $day['from'] ),
				/* translators: %s: weekday */
				esc_attr( sprintf( __( '%s from', 'sell-ai-services' ), $label ) ),
				esc_attr( (string) $day['to'] ),
				/* translators: %s: weekday */
				esc_attr( sprintf( __( '%s to', 'sell-ai-services' ), $label ) )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Save handler (admin-post).
	 */
	public static function save(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( self::NONCE );
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		// Each value is sanitized by type in SellAI_Svc_Settings::sanitize().
		$input = isset( $_POST['sellai_svc'] ) && is_array( $_POST['sellai_svc'] ) ? wp_unslash( $_POST['sellai_svc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		SellAI_Svc_Settings::save_section( $section, $input );
		delete_transient( SellAI_Svc_AI::READY_TRANSIENT );
		$tab  = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'settings';
		$args = 'settings' === $tab ? array( 'section' => $section, 'sellai_svc_msg' => 'saved' ) : array( 'sellai_svc_msg' => 'saved' );
		wp_safe_redirect( SellAI_Svc_Admin::url( $tab, $args ) );
		exit;
	}

	/**
	 * Remove the saved API key.
	 */
	public static function forget_key(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'sellai_svc_forget_key' );
		SellAI_Svc_Settings::delete( 'openai_api_key' );
		wp_safe_redirect( SellAI_Svc_Admin::url( 'settings', array( 'section' => 'general', 'sellai_svc_msg' => 'key_forgot' ) ) );
		exit;
	}

	/**
	 * AJAX: test the typed key, or the saved one.
	 */
	public static function test_key(): void {
		check_ajax_referer( 'sellai_svc_admin', 'nonce' );
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$key    = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';
		$result = SellAI_Svc_AI::test_connection( $key );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		delete_option( SellAI_Svc_OpenAI::LAST_ERROR_OPTION );
		wp_send_json_success();
	}
}
