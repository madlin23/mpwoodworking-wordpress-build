<?php
/**
 * Entfernt die gespeicherten Inventur-Haken beim Löschen des Plugins.
 *
 * @package MPWoodworkingInventur
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mpw_inventur_dezember' );
delete_option( 'mpw_inventur_shop_links' );
