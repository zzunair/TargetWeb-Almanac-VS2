<?php
/**
 * Required plugins admin notice with one-click Install & Activate.
 *
 * Prompts administrators to install or activate required TargetWeb plugins
 * directly from their latest GitHub release zip without manual upload.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'tw_get_required_plugins_list' ) ) {
	function tw_get_required_plugins_list() {
		return array(
			'targetweb'            => array(
				'slug'         => 'targetweb',
				'name'         => 'TargetWeb',
				'file'         => 'targetweb.php',
				'zip_url'      => 'https://github.com/zzunair/TargetWeb-WP-Plugin/releases/latest/download/targetweb.zip',
				'download_url' => 'https://github.com/zzunair/TargetWeb-WP-Plugin/releases/latest',
			),
			'tw-smart-collections' => array(
				'slug'         => 'tw-smart-collections',
				'name'         => 'TW Smart Collections',
				'file'         => 'tw-smart-collections.php',
				'zip_url'      => 'https://github.com/zzunair/TargetWeb-Smart-Collections/releases/latest/download/tw-smart-collections.zip',
				'download_url' => 'https://github.com/zzunair/TargetWeb-Smart-Collections/releases/latest',
			),
			'wordpress-seo'        => array(
				'slug'         => 'wordpress-seo',
				'name'         => 'Yoast SEO',
				'file'         => 'wp-seo.php',
				'zip_url'      => 'https://downloads.wordpress.org/plugin/wordpress-seo.latest-stable.zip',
				'download_url' => 'https://wordpress.org/plugins/wordpress-seo/',
			),
		);
	}
}

if ( ! function_exists( 'tw_find_installed_plugin_file' ) ) {
	function tw_find_installed_plugin_file( $main_filename ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		// More than one copy can be installed, so prefer the active one.
		$found = '';
		foreach ( array_keys( get_plugins() ) as $plugin_file ) {
			if ( basename( $plugin_file ) !== $main_filename ) {
				continue;
			}
			if ( is_plugin_active( $plugin_file ) ) {
				return $plugin_file;
			}
			if ( '' === $found ) {
				$found = $plugin_file;
			}
		}
		return $found;
	}
}

if ( ! function_exists( 'tw_handle_install_required_plugin' ) ) {
	function tw_handle_install_required_plugin() {
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to install plugins.', 'targetweb' ) );
		}

		$slug    = isset( $_GET['plugin'] ) ? sanitize_key( wp_unslash( $_GET['plugin'] ) ) : '';
		$plugins = tw_get_required_plugins_list();

		if ( empty( $slug ) || ! isset( $plugins[ $slug ] ) ) {
			wp_die( esc_html__( 'Invalid required plugin.', 'targetweb' ) );
		}

		check_admin_referer( 'tw_install_plugin_' . $slug );

		$plugin      = $plugins[ $slug ];
		$redirect    = wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' );
		$redirect    = remove_query_arg( array( 'tw_plugin_installed', 'tw_plugin_error' ), $redirect );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$installed_file = tw_find_installed_plugin_file( $plugin['file'] );

		if ( ! $installed_file ) {
			$skin     = new Automatic_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			$result   = $upgrader->install( $plugin['zip_url'] );

			if ( is_wp_error( $result ) || ! $result ) {
				$msg = is_wp_error( $result ) ? $result->get_error_message() : __( 'Could not download or install the plugin package.', 'targetweb' );
				wp_safe_redirect( add_query_arg( 'tw_plugin_error', rawurlencode( $plugin['name'] . ': ' . $msg ), $redirect ) );
				exit;
			}

			wp_cache_delete( 'plugins', 'plugins' );
			$installed_file = tw_find_installed_plugin_file( $plugin['file'] );
		}

		if ( $installed_file && ! is_plugin_active( $installed_file ) ) {
			$activated = activate_plugin( $installed_file );
			if ( is_wp_error( $activated ) ) {
				wp_safe_redirect( add_query_arg( 'tw_plugin_error', rawurlencode( $plugin['name'] . ': ' . $activated->get_error_message() ), $redirect ) );
				exit;
			}
		}

		wp_safe_redirect( add_query_arg( 'tw_plugin_installed', rawurlencode( $plugin['name'] ), $redirect ) );
		exit;
	}
	add_action( 'admin_post_tw_install_required_plugin', 'tw_handle_install_required_plugin' );
}

if ( ! function_exists( 'tw_required_plugins_admin_notice' ) ) {
	function tw_required_plugins_admin_notice() {
		if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		if ( ! empty( $_GET['tw_plugin_installed'] ) ) {
			$name = sanitize_text_field( wp_unslash( $_GET['tw_plugin_installed'] ) );
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo '<strong>' . esc_html( $name ) . '</strong> ' . esc_html__( 'has been installed and activated.', 'targetweb' );
			echo '</p></div>';
		}

		if ( ! empty( $_GET['tw_plugin_error'] ) ) {
			$err = sanitize_text_field( wp_unslash( $_GET['tw_plugin_error'] ) );
			echo '<div class="notice notice-error is-dismissible"><p>';
			echo esc_html( $err );
			echo '</p></div>';
		}

		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$missing = array();

		foreach ( tw_get_required_plugins_list() as $plugin ) {
			$installed_file = tw_find_installed_plugin_file( $plugin['file'] );

			if ( $installed_file && is_plugin_active( $installed_file ) ) {
				continue;
			}

			$plugin['installed_file'] = $installed_file;
			$missing[]                = $plugin;
		}

		if ( empty( $missing ) ) {
			return;
		}

		$theme_name = wp_get_theme()->get( 'Name' );

		echo '<div class="notice notice-error">';
		echo '<p><strong>' . esc_html( $theme_name ) . ':</strong> The following required plugin' . ( count( $missing ) > 1 ? 's are' : ' is' ) . ' not active. Click below to install and activate ' . ( count( $missing ) > 1 ? 'them' : 'it' ) . ':</p>';
		echo '<ul style="margin:0 0 10px 18px;list-style:disc;">';

		foreach ( $missing as $plugin ) {
			echo '<li style="margin-bottom:6px;">';
			echo '<strong>' . esc_html( $plugin['name'] ) . '</strong> &mdash; ';

			if ( $plugin['installed_file'] ) {
				$activate_url = wp_nonce_url(
					admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin['installed_file'] ) ),
					'activate-plugin_' . $plugin['installed_file']
				);
				echo '<a href="' . esc_url( $activate_url ) . '" class="button button-primary button-small">Activate Plugin</a>';
			} else {
				$install_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=tw_install_required_plugin&plugin=' . rawurlencode( $plugin['slug'] ) ),
					'tw_install_plugin_' . $plugin['slug']
				);
				echo '<a href="' . esc_url( $install_url ) . '" class="button button-primary button-small">Install &amp; Activate</a>';
			}

			echo '</li>';
		}

		echo '</ul>';
		echo '</div>';
	}
	add_action( 'admin_notices', 'tw_required_plugins_admin_notice' );
}
