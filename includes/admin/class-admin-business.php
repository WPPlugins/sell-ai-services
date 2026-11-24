<?php
/**
 * Services and Business tabs.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Services list (editable table) and company details.
 */
class SellAI_Svc_Admin_Business {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_sellai_svc_save_services', array( __CLASS__, 'save_services' ) );
		add_action( 'admin_post_sellai_svc_delete_services', array( __CLASS__, 'delete_services' ) );
	}

	/**
	 * Business tab: company details form.
	 */
	public static function render_company(): void {
		echo '<p class="description sellai-svc-intro">' . esc_html__( 'The assistant uses these details to answer questions about where you are, when you are open and how to book. Leave a field empty if it does not apply.', 'sell-ai-services' ) . '</p>';
		SellAI_Svc_Admin_Settings::render_form( 'company', __( 'Business details', 'sell-ai-services' ), 'business' );
	}

	/**
	 * Services tab: one editable row per service.
	 */
	public static function render_services(): void {
		$services = SellAI_Svc_Business::services();
		$saved    = count( $services );
		if ( ! $services ) {
			$services = array( array( 'id' => '', 'name' => '', 'description' => '', 'price' => '', 'duration' => '', 'url' => '', 'active' => 1 ) );
		}
		?>
		<p class="description sellai-svc-intro"><?php esc_html_e( 'List your services. Price and duration are free text, e.g. "from 80 zł", "150-200 zł", "quote after inspection", "60 min", "2-3 days". The assistant quotes only what is here.', 'sell-ai-services' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-card sellai-svc-services-form">
			<input type="hidden" name="action" value="sellai_svc_save_services">
			<?php wp_nonce_field( 'sellai_svc_save_services' ); ?>
			<h2><?php esc_html_e( 'Services and prices', 'sell-ai-services' ); ?></h2>
			<table class="widefat striped sellai-svc-services">
				<thead>
					<tr>
						<th class="sellai-svc-col-name"><?php esc_html_e( 'Service', 'sell-ai-services' ); ?></th>
						<th class="sellai-svc-col-price"><?php esc_html_e( 'Price', 'sell-ai-services' ); ?></th>
						<th class="sellai-svc-col-duration"><?php esc_html_e( 'Duration', 'sell-ai-services' ); ?></th>
						<th class="sellai-svc-col-active"><?php esc_html_e( 'Active', 'sell-ai-services' ); ?></th>
						<th class="sellai-svc-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'sell-ai-services' ); ?></span></th>
					</tr>
				</thead>
				<tbody id="sellai-svc-service-rows">
					<?php
					foreach ( array_values( $services ) as $i => $svc ) {
						self::service_row( (string) $i, $svc );
					}
					?>
				</tbody>
			</table>
			<template id="sellai-svc-service-template">
				<?php self::service_row( '__i__', array( 'id' => '', 'name' => '', 'description' => '', 'price' => '', 'duration' => '', 'url' => '', 'active' => 1 ) ); ?>
			</template>
			<p>
				<button type="button" class="button" id="sellai-svc-add-service"><?php esc_html_e( '+ Add service', 'sell-ai-services' ); ?></button>
			</p>
			<?php submit_button( __( 'Save services', 'sell-ai-services' ) ); ?>
		</form>
		<?php if ( $saved > 0 ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-delete-form sellai-svc-delete-all" data-confirm="<?php esc_attr_e( 'Delete all services? This cannot be undone.', 'sell-ai-services' ); ?>">
				<input type="hidden" name="action" value="sellai_svc_delete_services">
				<?php wp_nonce_field( 'sellai_svc_delete_services' ); ?>
				<button type="submit" class="button-link button-link-delete">
					<?php
					/* translators: %d: number of services */
					echo esc_html( sprintf( __( 'Delete all services (%d)', 'sell-ai-services' ), $saved ) );
					?>
				</button>
			</form>
		<?php endif; ?>
		<?php
	}

	/**
	 * One service row (two table rows: main fields and details).
	 *
	 * @param string $i   Row index.
	 * @param array  $svc Service.
	 */
	private static function service_row( string $i, array $svc ): void {
		$n = 'services[' . $i . ']';
		?>
		<tr class="sellai-svc-service">
			<td>
				<input type="hidden" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( (string) $svc['id'] ); ?>">
				<input type="text" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( (string) $svc['name'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'e.g. Women\'s haircut', 'sell-ai-services' ); ?>" aria-label="<?php esc_attr_e( 'Service', 'sell-ai-services' ); ?>">
				<textarea name="<?php echo esc_attr( $n ); ?>[description]" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Short description (optional)', 'sell-ai-services' ); ?>" aria-label="<?php esc_attr_e( 'Description', 'sell-ai-services' ); ?>"><?php echo esc_textarea( (string) $svc['description'] ); ?></textarea>
				<input type="url" name="<?php echo esc_attr( $n ); ?>[url]" value="<?php echo esc_attr( (string) $svc['url'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Link to the service page (optional)', 'sell-ai-services' ); ?>" aria-label="<?php esc_attr_e( 'Link', 'sell-ai-services' ); ?>">
			</td>
			<td><input type="text" name="<?php echo esc_attr( $n ); ?>[price]" value="<?php echo esc_attr( (string) $svc['price'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'from 80 zł', 'sell-ai-services' ); ?>" aria-label="<?php esc_attr_e( 'Price', 'sell-ai-services' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $n ); ?>[duration]" value="<?php echo esc_attr( (string) $svc['duration'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( '60 min', 'sell-ai-services' ); ?>" aria-label="<?php esc_attr_e( 'Duration', 'sell-ai-services' ); ?>"></td>
			<td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[active]" value="0"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[active]" value="1" <?php checked( ! empty( $svc['active'] ) ); ?> aria-label="<?php esc_attr_e( 'Active', 'sell-ai-services' ); ?>"></td>
			<td class="sellai-svc-row-actions">
				<button type="button" class="button-link sellai-svc-move" data-dir="up" aria-label="<?php esc_attr_e( 'Move up', 'sell-ai-services' ); ?>">↑</button>
				<button type="button" class="button-link sellai-svc-move" data-dir="down" aria-label="<?php esc_attr_e( 'Move down', 'sell-ai-services' ); ?>">↓</button>
				<button type="button" class="button-link button-link-delete sellai-svc-remove"><?php esc_html_e( 'Remove', 'sell-ai-services' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save the services (admin-post).
	 */
	public static function save_services(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'sellai_svc_save_services' );
		// Each field is sanitized in SellAI_Svc_Business::save_services().
		$rows = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? wp_unslash( $_POST['services'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		SellAI_Svc_Business::save_services( $rows );
		wp_safe_redirect( SellAI_Svc_Admin::url( 'services', array( 'sellai_svc_msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * Delete every service (admin-post).
	 */
	public static function delete_services(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'sellai_svc_delete_services' );
		SellAI_Svc_Business::save_services( array() );
		wp_safe_redirect( SellAI_Svc_Admin::url( 'services', array( 'sellai_svc_msg' => 'svc_deleted' ) ) );
		exit;
	}
}
