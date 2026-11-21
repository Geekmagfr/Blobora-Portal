<?php
/**
 * Réglages du plugin (option unique `portail_asso_wp`).
 *
 * @package PortailAssoWp
 */

namespace PortailAssoWp;

defined( 'ABSPATH' ) || exit;

/**
 * Lecture et validation des réglages.
 */
final class Reglages {

	const OPTION = 'portail_asso_wp';

	/** Génération du cache : l'augmenter rend obsolètes toutes les réponses gardées. */
	const OPTION_GENERATION = 'portail_asso_wp_generation';

	const CACHE_DEFAUT = 5;

	const CACHE_MAX = 1440;

	/**
	 * Réglages complets, valeurs par défaut comprises.
	 *
	 * @return array{url: string, cache: int, texte_lien: string}
	 */
	public static function tous() {
		$valeurs = get_option( self::OPTION, array() );
		$valeurs = is_array( $valeurs ) ? $valeurs : array();

		return array(
			'url'        => isset( $valeurs['url'] ) && is_string( $valeurs['url'] ) ? $valeurs['url'] : '',
			'cache'      => isset( $valeurs['cache'] ) ? max( 0, min( self::CACHE_MAX, (int) $valeurs['cache'] ) ) : self::CACHE_DEFAUT,
			'texte_lien' => isset( $valeurs['texte_lien'] ) && is_string( $valeurs['texte_lien'] ) && '' !== $valeurs['texte_lien']
				? $valeurs['texte_lien']
				: __( 'Voir sur le portail de l’association', 'portail-asso-wp' ),
		);
	}

	/**
	 * Adresse du portail, sans barre finale (chaîne vide si non configurée).
	 */
	public static function url() {
		return self::tous()['url'];
	}

	/**
	 * Nettoie la saisie du formulaire de réglages (rappel de register_setting).
	 *
	 * @param mixed $saisie Valeurs postées.
	 * @return array{url: string, cache: int, texte_lien: string}
	 */
	public static function nettoyer( $saisie ) {
		$saisie = is_array( $saisie ) ? $saisie : array();
		$url    = isset( $saisie['url'] ) ? self::normaliser_url( (string) $saisie['url'] ) : '';
		if ( null === $url ) {
			add_settings_error( self::OPTION, 'url', __( 'Adresse du portail non valable : indiquez par exemple https://portail.mon-asso.fr.', 'portail-asso-wp' ) );
			$url = self::url();
		}
		$cache = isset( $saisie['cache'] ) ? (int) $saisie['cache'] : self::CACHE_DEFAUT;

		// Nouveaux réglages : les réponses gardées en cache ne valent plus.
		self::vider_cache();

		return array(
			'url'        => $url,
			'cache'      => max( 0, min( self::CACHE_MAX, $cache ) ),
			'texte_lien' => isset( $saisie['texte_lien'] ) ? sanitize_text_field( wp_unslash( (string) $saisie['texte_lien'] ) ) : '',
		);
	}

	/**
	 * Adresse http(s) d'un portail, sans chemin de requête ni barre finale ;
	 * chaîne vide si la saisie est vide, null si elle n'est pas valable.
	 *
	 * @param string $saisie Adresse saisie.
	 * @return string|null
	 */
	public static function normaliser_url( $saisie ) {
		$saisie = trim( $saisie );
		if ( '' === $saisie ) {
			return '';
		}
		if ( 1 !== preg_match( '#^https?://#i', $saisie ) ) {
			return null;
		}
		$url     = esc_url_raw( $saisie, array( 'http', 'https' ) );
		$parties = wp_parse_url( $url );
		if ( '' === $url || ! is_array( $parties ) || empty( $parties['host'] ) || isset( $parties['query'] ) || isset( $parties['fragment'] ) ) {
			return null;
		}

		return untrailingslashit( $url );
	}

	/**
	 * Génération courante du cache.
	 */
	public static function generation() {
		return (int) get_option( self::OPTION_GENERATION, 1 );
	}

	/**
	 * Rend obsolètes toutes les réponses du portail gardées en cache.
	 */
	public static function vider_cache() {
		update_option( self::OPTION_GENERATION, self::generation() + 1, false );
	}
}
