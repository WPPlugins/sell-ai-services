<?php
/**
 * Start tab: setup checklist and basic numbers.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Start tab.
 */
class SellAI_Svc_Admin_Start {

	/**
	 * Output.
	 */
	public static function render(): void {
		$stats = SellAI_Svc_Conversations::stats();
		$usage = SellAI_Svc_Limits::daily_usage();
		$limit = (int) SellAI_Svc_Settings::get( 'daily_api_limit', 0 );
		$missed = SellAI_Svc_Conversations::count_missed( gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) );
		$steps = array(
			array(
				'done'  => SellAI_Svc_AI::ready(),
				'label' => __( 'Connect AI: WordPress AI or your OpenAI key', 'sell-ai-services' ),
				'url'   => SellAI_Svc_Admin::url( 'settings', array( 'section' => 'general' ) ),
			),
			array(
				'done'  => (bool) SellAI_Svc_Business::active_services(),
				'label' => __( 'Add your services with prices and duration', 'sell-ai-services' ),
				'url'   => SellAI_Svc_Admin::url( 'services' ),
			),
			array(
				'done'  => SellAI_Svc_Business::has_hours( (array) SellAI_Svc_Settings::get( 'hours', array() ) ) || '' !== trim( (string) SellAI_Svc_Settings::get( 'address', '' ) ),
				'label' => __( 'Enter your opening hours, address and contact details', 'sell-ai-services' ),
				'url'   => SellAI_Svc_Admin::url( 'business' ),
			),
			array(
				'done'  => (bool) SellAI_Svc_Knowledge::all( array( 'active' => 1 ) ),
				'label' => __( 'Import pages with information for customers (FAQ, pricing, rules)', 'sell-ai-services' ),
				'url'   => SellAI_Svc_Admin::url( 'knowledge', array( 'view' => 'import' ) ),
			),
			array(
				'done'  => '' !== trim( (string) SellAI_Svc_Settings::get( 'welcome', '' ) ),
				'label' => __( 'Set the welcome message and the colour of the chat', 'sell-ai-services' ),
				'url'   => SellAI_Svc_Admin::url( 'settings', array( 'section' => 'widget' ) ),
			),
		);
		/**
		 * Filters the setup checklist on the Start tab.
		 *
		 * @param array $steps [ done, label, url ].
		 */
		$steps = (array) apply_filters( 'sellai_svc_setup_steps', $steps );
		$done  = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
		?>
		<div class="sellai-svc-grid">
			<div>
				<div class="sellai-svc-card">
					<h2>
						<?php esc_html_e( 'Getting started', 'sell-ai-services' ); ?>
						<span class="sellai-svc-badge"><?php echo esc_html( $done . '/' . count( $steps ) ); ?></span>
					</h2>
					<ol class="sellai-svc-steps">
						<?php foreach ( $steps as $step ) : ?>
							<li class="<?php echo $step['done'] ? 'is-done' : ''; ?>">
								<span class="sellai-svc-step-icon" aria-hidden="true"><?php echo $step['done'] ? '✓' : ''; ?></span>
								<a href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a>
								<?php if ( $step['done'] ) : ?>
									<span class="screen-reader-text"><?php esc_html_e( '(done)', 'sell-ai-services' ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ol>
					<?php if ( SellAI_Svc_Frontend::should_show() ) : ?>
						<p><a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the website and try the chat', 'sell-ai-services' ); ?></a></p>
					<?php endif; ?>
				</div>
			</div>
			<div>
				<div class="sellai-svc-card">
					<h2><?php esc_html_e( 'Enquiries', 'sell-ai-services' ); ?></h2>
					<ul class="sellai-svc-stats">
						<li><strong><?php echo esc_html( number_format_i18n( SellAI_Svc_Enquiries::count( array( 'status' => 'new' ) ) ) ); ?></strong> <?php esc_html_e( 'new', 'sell-ai-services' ); ?></li>
						<li><strong><?php echo esc_html( number_format_i18n( SellAI_Svc_Enquiries::count() ) ); ?></strong> <?php esc_html_e( 'total', 'sell-ai-services' ); ?></li>
					</ul>
					<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'enquiries' ) ); ?>"><?php esc_html_e( 'View enquiries →', 'sell-ai-services' ); ?></a></p>
					<?php if ( $missed > 0 ) : ?>
						<p class="sellai-svc-missed">
							<?php
							/* translators: %s: number of conversations */
							echo esc_html( sprintf( _n( '%s visitor in the last 7 days wanted to be contacted but did not send an enquiry.', '%s visitors in the last 7 days wanted to be contacted but did not send an enquiry.', $missed, 'sell-ai-services' ), number_format_i18n( $missed ) ) );
							?>
							<a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'conversations', array( 'view' => 'missed' ) ) ); ?>"><?php esc_html_e( 'See missed contacts →', 'sell-ai-services' ); ?></a>
						</p>
					<?php endif; ?>
				</div>
				<div class="sellai-svc-card">
					<h2><?php esc_html_e( 'Conversations', 'sell-ai-services' ); ?></h2>
					<ul class="sellai-svc-stats">
						<li><strong><?php echo esc_html( number_format_i18n( $stats['today'] ) ); ?></strong> <?php esc_html_e( 'today', 'sell-ai-services' ); ?></li>
						<li><strong><?php echo esc_html( number_format_i18n( $stats['week'] ) ); ?></strong> <?php esc_html_e( 'last 7 days', 'sell-ai-services' ); ?></li>
						<li><strong><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></strong> <?php esc_html_e( 'total', 'sell-ai-services' ); ?></li>
					</ul>
					<p class="description">
						<?php
						if ( $limit > 0 ) {
							/* translators: 1: AI replies today, 2: daily limit */
							printf( esc_html__( 'AI replies today: %1$s of %2$s (daily limit).', 'sell-ai-services' ), esc_html( number_format_i18n( $usage['count'] ) ), esc_html( number_format_i18n( $limit ) ) );
						} else {
							/* translators: %s: AI replies today */
							printf( esc_html__( 'AI replies today: %s.', 'sell-ai-services' ), esc_html( number_format_i18n( $usage['count'] ) ) );
						}
						?>
					</p>
					<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'conversations' ) ); ?>"><?php esc_html_e( 'View conversations →', 'sell-ai-services' ); ?></a></p>
				</div>
				<?php if ( ! defined( 'SELLAI_SVC_PRO_VERSION' ) ) : ?>
					<div class="sellai-svc-card sellai-svc-pro-card">
						<h2><?php esc_html_e( 'Pro add-on', 'sell-ai-services' ); ?></h2>
						<ul class="sellai-svc-pro-list">
							<li><?php esc_html_e( 'AI suggestions of services, prices and opening hours from your pages', 'sell-ai-services' ); ?></li>
							<li><?php esc_html_e( 'Knowledge base that updates itself when you edit a page', 'sell-ai-services' ); ?></li>
							<li><?php esc_html_e( 'Semantic search, extra form fields and e-mail addresses per service, webhooks', 'sell-ai-services' ); ?></li>
						</ul>
						<p><a href="<?php echo esc_url( SELLAI_SVC_PRO_PAGE ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See Pro (one-time payment) →', 'sell-ai-services' ); ?></a></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
