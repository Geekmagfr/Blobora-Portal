<?php
/**
 * Client de l'API publique du portail (API.md §1), en lecture seule.
 *
 * @package PortailAssoWp
 */

namespace PortailAssoWp;

defined( 'ABSPATH' ) || exit;

/**
 * Appels côté serveur (wp_remote_get), réponses gardées en cache (transients).
 *
 * Si le portail ne répond pas (réseau, erreur 5xx), la dernière réponse valable
 * est servie pendant 24 heures : le site garde son catalogue lors d'une coupure.
 * Une réponse 404 ou 401 n'est jamais remplacée par une copie de secours (objet
 * vendu, consultation désactivée).
 */
final class Client {

	const DELAI = 5;

	const SECOURS = DAY_IN_SECONDS;

	const TAILLE_MAX = 2097152;

	/**
	 * GET sur l'API publique.
	 *
	 * @param string               $chemin Chemin sous /api/v1/public (ex. « /objets »).
	 * @param array<string, mixed> $parametres Paramètres de requête (valeurs vides ignorées).
	 * @return array<string, mixed>|\WP_Error Réponse décodée (clé « donnees »), ou erreur.
	 */
	public static function get( $chemin, array $parametres = array() ) {
		$base = Reglages::url();
		if ( '' === $base ) {
			return new \WP_Error( 'pa_non_configure', __( 'L’adresse du portail n’est pas réglée (Réglages → Portail-asso).', 'portail-asso-wp' ) );
		}
		$parametres = array_filter(
			$parametres,
			static function ( $valeur ) {
				return null !== $valeur && '' !== $valeur;
			}
		);
		ksort( $parametres );
		$url = $base . '/api/v1/public' . $chemin . ( array() === $parametres ? '' : '?' . http_build_query( $parametres, '', '&', PHP_QUERY_RFC3986 ) );

		$cle     = 'pa_wp_' . Reglages::generation() . '_' . md5( $url );
		$secours = 'pa_wp_s_' . md5( $url );
		$duree   = Reglages::tous()['cache'] * MINUTE_IN_SECONDS;
		if ( $duree > 0 ) {
			$garde = get_transient( $cle );
			if ( is_array( $garde ) ) {
				return $garde;
			}
		}

		// wp_remote_get (et non wp_safe_remote_get) : l'adresse est fixée par un administrateur
		// et le portail peut être hébergé sur le même serveur ou le réseau local.
		$reponse = wp_remote_get(
			$url,
			array(
				'timeout'             => self::DELAI,
				'redirection'         => 2,
				'limit_response_size' => self::TAILLE_MAX,
				'user-agent'          => 'portail-asso-wp/' . PORTAIL_ASSO_WP_VERSION . '; ' . home_url( '/' ),
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		$statut = is_wp_error( $reponse ) ? 0 : (int) wp_remote_retrieve_response_code( $reponse );

		if ( 401 === $statut ) {
			return new \WP_Error( 'pa_desactive', __( 'La consultation publique est désactivée sur le portail.', 'portail-asso-wp' ) );
		}
		if ( 404 === $statut ) {
			return new \WP_Error( 'pa_introuvable', __( 'Cet objet n’est plus disponible.', 'portail-asso-wp' ) );
		}
		$donnees = 200 === $statut ? json_decode( wp_remote_retrieve_body( $reponse ), true ) : null;
		// Réponse valable : « donnees » (objets, catégories) ou « api » (/sante).
		if ( ! is_array( $donnees ) || ! ( array_key_exists( 'donnees', $donnees ) || array_key_exists( 'api', $donnees ) ) ) {
			$copie = get_transient( $secours );
			if ( is_array( $copie ) ) {
				return $copie;
			}
			$detail = is_wp_error( $reponse ) ? $reponse->get_error_message() : sprintf( 'HTTP %d', $statut );

			/* translators: %s : détail technique de l'erreur. */
			return new \WP_Error( 'pa_injoignable', sprintf( __( 'Le portail ne répond pas correctement (%s).', 'portail-asso-wp' ), $detail ) );
		}

		if ( $duree > 0 ) {
			set_transient( $cle, $donnees, $duree );
		}
		set_transient( $secours, $donnees, self::SECOURS );

		return $donnees;
	}
}
