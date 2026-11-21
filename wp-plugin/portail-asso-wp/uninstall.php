<?php
/**
 * Désinstallation : supprime les réglages. Les réponses gardées en cache
 * (transients) expirent d'elles-mêmes.
 *
 * @package PortailAssoWp
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'portail_asso_wp' );
delete_option( 'portail_asso_wp_generation' );
