<?php
/**
 * Page Réglages → Portail-asso.
 *
 * @package PortailAssoWp
 */

namespace PortailAssoWp;

defined( 'ABSPATH' ) || exit;

/**
 * Réglages (adresse du portail, durée du cache, texte du lien), test de la
 * connexion et vidage du cache. Réservé aux administrateurs (manage_options).
 */
final class Admin {

	const PAGE = 'portail-asso-wp';

	/**
	 * Accroche les actions d'administration.
	 */
	public static function enregistrer() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'champs' ) );
		add_action( 'admin_post_portail_asso_wp_tester', array( self::class, 'tester' ) );
		add_action( 'admin_post_portail_asso_wp_vider', array( self::class, 'vider' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PORTAIL_ASSO_WP_FICHIER ), array( self::class, 'lien_reglages' ) );
	}

	/**
	 * Entrée du menu Réglages.
	 */
	public static function menu() {
		add_options_page( __( 'Portail-asso', 'portail-asso-wp' ), __( 'Portail-asso', 'portail-asso-wp' ), 'manage_options', self::PAGE, array( self::class, 'page' ) );
	}

	/**
	 * Lien « Réglages » dans la liste des extensions.
	 *
	 * @param array<int, string> $liens Liens existants.
	 * @return array<int, string>
	 */
	public static function lien_reglages( $liens ) {
		array_unshift( $liens, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Réglages', 'portail-asso-wp' ) . '</a>' );

		return $liens;
	}

	/**
	 * Déclare l'option et ses champs (Settings API).
	 */
	public static function champs() {
		register_setting(
			self::PAGE,
			Reglages::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Reglages::class, 'nettoyer' ),
				'default'           => array(),
			)
		);
		add_settings_section( 'pa_portail', __( 'Connexion au portail', 'portail-asso-wp' ), '__return_false', self::PAGE );

		$reglages = Reglages::tous();
		$nom      = Reglages::OPTION;
		add_settings_field(
			'pa_url',
			__( 'Adresse du portail', 'portail-asso-wp' ),
			static function () use ( $reglages, $nom ) {
				echo '<input type="url" class="regular-text" id="pa_url" name="' . esc_attr( $nom ) . '[url]" value="' . esc_attr( $reglages['url'] ) . '" placeholder="https://portail.mon-asso.fr">';
				echo '<p class="description">' . esc_html__( 'Adresse de votre portail-asso, sans chemin. La consultation publique doit y être activée (Paramètres → Consultation publique).', 'portail-asso-wp' ) . '</p>';
			},
			self::PAGE,
			'pa_portail',
			array( 'label_for' => 'pa_url' )
		);
		add_settings_field(
			'pa_cache',
			__( 'Durée du cache', 'portail-asso-wp' ),
			static function () use ( $reglages, $nom ) {
				echo '<input type="number" class="small-text" id="pa_cache" min="0" max="' . (int) Reglages::CACHE_MAX . '" name="' . esc_attr( $nom ) . '[cache]" value="' . (int) $reglages['cache'] . '"> ' . esc_html__( 'minutes', 'portail-asso-wp' );
				echo '<p class="description">' . esc_html__( 'Le site garde les réponses du portail pendant cette durée (5 minutes par défaut ; 0 pour interroger le portail à chaque visite).', 'portail-asso-wp' ) . '</p>';
			},
			self::PAGE,
			'pa_portail',
			array( 'label_for' => 'pa_cache' )
		);
		add_settings_field(
			'pa_texte_lien',
			__( 'Texte du lien vers le portail', 'portail-asso-wp' ),
			static function () use ( $reglages, $nom ) {
				echo '<input type="text" class="regular-text" id="pa_texte_lien" name="' . esc_attr( $nom ) . '[texte_lien]" value="' . esc_attr( $reglages['texte_lien'] ) . '">';
				echo '<p class="description">' . esc_html__( 'Affiché sous la fiche d’un objet.', 'portail-asso-wp' ) . '</p>';
			},
			self::PAGE,
			'pa_portail',
			array( 'label_for' => 'pa_texte_lien' )
		);
	}

	/**
	 * Page de réglages.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$resultat = get_transient( 'pa_wp_test_' . get_current_user_id() );
		delete_transient( 'pa_wp_test_' . get_current_user_id() );

		echo '<div class="wrap"><h1>' . esc_html__( 'Portail-asso', 'portail-asso-wp' ) . '</h1>';
		if ( is_array( $resultat ) ) {
			echo '<div class="notice notice-' . ( $resultat['ok'] ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $resultat['message'] ) . '</p></div>';
		}
		settings_errors( Reglages::OPTION );
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		do_settings_sections( self::PAGE );
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Vérifier et entretenir', 'portail-asso-wp' ) . '</h2><p>';
		foreach ( array(
			'portail_asso_wp_tester' => __( 'Tester la connexion', 'portail-asso-wp' ),
			'portail_asso_wp_vider'  => __( 'Vider le cache', 'portail-asso-wp' ),
		) as $action => $libelle ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:.5em">';
			echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
			wp_nonce_field( $action );
			submit_button( $libelle, 'secondary', 'submit', false );
			echo '</form>';
		}
		echo '</p>';

		echo '<h2>' . esc_html__( 'Utilisation', 'portail-asso-wp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Ajoutez le bloc « Catalogue portail-asso » à une page, ou le shortcode :', 'portail-asso-wp' ) . '</p>';
		echo '<p><code>[pa_stock liste="vente" colonnes="3" par_page="12" filtres="oui"]</code></p>';
		echo '<ul style="list-style:disc;margin-left:2em">';
		echo '<li><code>liste</code> : ' . esc_html__( 'destination (vente, pret…) ; vide : toutes les destinations publiées', 'portail-asso-wp' ) . '</li>';
		echo '<li><code>famille</code>, <code>categorie</code>, <code>taille</code> : ' . esc_html__( 'restreindre la liste (codes du portail)', 'portail-asso-wp' ) . '</li>';
		echo '<li><code>colonnes</code> : ' . esc_html__( '1 à 6 (3 par défaut)', 'portail-asso-wp' ) . ' ; <code>par_page</code> : ' . esc_html__( '1 à 100 (12 par défaut)', 'portail-asso-wp' ) . '</li>';
		echo '<li><code>filtres="oui"</code> : ' . esc_html__( 'le visiteur peut filtrer par catégorie et par taille', 'portail-asso-wp' ) . '</li>';
		echo '</ul></div>';
	}

	/**
	 * Teste /api/v1/public/sante sans passer par le cache.
	 */
	public static function tester() {
		self::verifier( 'portail_asso_wp_tester' );
		Reglages::vider_cache();
		$reponse = Client::get( '/sante' );
		if ( is_wp_error( $reponse ) ) {
			$resultat = array( 'ok' => false, 'message' => $reponse->get_error_message() );
		} else {
			$version = isset( $reponse['version'] ) && is_scalar( $reponse['version'] ) ? (string) $reponse['version'] : '?';
			/* translators: %s : version du portail. */
			$resultat = array( 'ok' => true, 'message' => sprintf( __( 'Connexion réussie : portail-asso %s, consultation publique active.', 'portail-asso-wp' ), $version ) );
		}
		self::revenir( $resultat );
	}

	/**
	 * Vide le cache des réponses du portail.
	 */
	public static function vider() {
		self::verifier( 'portail_asso_wp_vider' );
		Reglages::vider_cache();
		self::revenir( array( 'ok' => true, 'message' => __( 'Cache vidé : les prochaines visites interrogeront le portail.', 'portail-asso-wp' ) ) );
	}

	/**
	 * Droits et jeton anti-CSRF (nonce).
	 *
	 * @param string $action Action vérifiée.
	 */
	private static function verifier( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Action réservée aux administrateurs.', 'portail-asso-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Retour à la page de réglages avec un message.
	 *
	 * @param array{ok: bool, message: string} $resultat Message à afficher.
	 */
	private static function revenir( array $resultat ) {
		set_transient( 'pa_wp_test_' . get_current_user_id(), $resultat, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}
}
