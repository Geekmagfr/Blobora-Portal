<?php
/**
 * Plugin Name:       Portail-asso – catalogue
 * Plugin URI:        https://github.com/Geekmagfr/portail-asso
 * Description:       Affiche sur le site de l'association les objets publiés par portail-asso (vélos à vendre ou à prêter…) grâce à son API publique en lecture seule. Shortcode [pa_stock] et bloc « Catalogue portail-asso ».
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Eric Fourchon
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       portail-asso-wp
 * Domain Path:       /languages
 *
 * Copyright (C) 2026 Eric Fourchon et les contributeurs de portail-asso.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation; either version 2 of the License, or (at your option) any later version.
 */

defined( 'ABSPATH' ) || exit;

define( 'PORTAIL_ASSO_WP_VERSION', '1.0.0' );
define( 'PORTAIL_ASSO_WP_FICHIER', __FILE__ );

require_once __DIR__ . '/includes/class-reglages.php';
require_once __DIR__ . '/includes/class-client.php';
require_once __DIR__ . '/includes/class-rendu.php';
require_once __DIR__ . '/includes/class-catalogue.php';
require_once __DIR__ . '/includes/class-admin.php';

add_action( 'init', array( 'PortailAssoWp\\Catalogue', 'enregistrer' ) );
add_action( 'init', static function () {
	load_plugin_textdomain( 'portail-asso-wp', false, dirname( plugin_basename( PORTAIL_ASSO_WP_FICHIER ) ) . '/languages' );
} );

if ( is_admin() ) {
	PortailAssoWp\Admin::enregistrer();
}
