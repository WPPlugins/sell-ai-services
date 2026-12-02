<?php
/**
 * Plugin Name:       Sell.AI Assistant for Services
 * Plugin URI:        https://trysellai.com/asystent-ai-dla-uslug/
 * Description:       AI chat assistant for service businesses: answers questions about your services, prices and opening hours, and collects enquiries and booking requests. No WooCommerce required.
 * Version:           1.0.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            creatywniwsieci.pl
 * Author URI:        https://creatywniwsieci.pl/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sell-ai-services
 * Domain Path:       /languages
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

define( 'SELLAI_SVC_VERSION', '1.0.2' );
define( 'SELLAI_SVC_PRO_PAGE', 'https://trysellai.com/asystent-ai-dla-uslug/' );
define( 'SELLAI_SVC_FILE', __FILE__ );
define( 'SELLAI_SVC_DIR', plugin_dir_path( __FILE__ ) );
define( 'SELLAI_SVC_URL', plugin_dir_url( __FILE__ ) );
define( 'SELLAI_SVC_BASE', plugin_basename( __FILE__ ) );

require_once SELLAI_SVC_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( 'SellAI_Svc_Plugin', 'boot' ), 20 );
add_action( 'init', array( 'SellAI_Svc_Plugin', 'load_fallback_translation' ), 0 );

register_activation_hook( __FILE__, array( 'SellAI_Svc_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SellAI_Svc_Plugin', 'deactivate' ) );
