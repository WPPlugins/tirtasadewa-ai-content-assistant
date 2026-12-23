<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Klien AI full: endpoint OpenAI-compatible + API key MILIK PENGGUNA.
 * Kunci hanya tersimpan (terenkripsi) di situs pengguna, dikirim hanya
 * ke endpoint yang pengguna isi sendiri, tidak pernah ke server pembuat
 * plugin, dan tidak pernah ditulis ke log.
 */
class TACA_AI_Client {
	/** Any AI route available: WP core AI Client or the own-key endpoint. */
	public static function configured() {
		return self::core_supported() || self::own_key_configured();
	}
	public static function own_key_configured() {
		$s = TACA_Settings::get();
		return '' !== trim( (string) $s['api_key'] ) && '' !== trim( (string) $s['base_url'] ) && '' !== trim( (string) $s['model'] );
	}
	/**
	 * WordPress core AI Client (WordPress 7.0+, provider configured by the
	 * site owner under Settings > Connectors). Credentials stay managed by
	 * WordPress; this plugin never sees or stores them.
	 */
	public static function core_supported() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) { return false; }
		try {
			return (bool) wp_ai_client_prompt( 'test' )
				->using_temperature( 0.7 )
				->is_supported_for_text_generation();
		} catch ( Throwable $e ) {
			return false;
		}
	}
	/** Endpoint wajib HTTPS (http hanya localhost untuk uji lokal). */
	public static function endpoint_ok( $url ) {
		$p = wp_parse_url( (string) $url );
		if ( ! $p || empty( $p['host'] ) ) { return false; }
		if ( 'https' === ( $p['scheme'] ?? '' ) ) {
			// Tolak host IP privat/loopback (anti-SSRF ke jaringan situs).
			$host = strtolower( $p['host'] );
			if ( 'localhost' === $host ) { return false; }
			if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) { return false; }
			return true;
		}
		return 'http' === ( $p['scheme'] ?? '' ) && in_array( strtolower( $p['host'] ), array( 'localhost', '127.0.0.1' ), true );
	}
	public static function complete( $system, $user, $override = array(), $opts = array() ) {
		// Preferred route: WordPress core AI Client, unless the caller passed
		// explicit endpoint credentials to test (settings connection test).
		$has_override = false;
		foreach ( (array) $override as $v ) { if ( '' !== trim( (string) $v ) ) { $has_override = true; break; } }
		if ( ! $has_override && self::core_supported() ) {
			try {
				$text = wp_ai_client_prompt( $user )
					->using_system_instruction( $system )
					->using_temperature( isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.7 )
					->generate_text();
			} catch ( Throwable $e ) {
				$text = new WP_Error( 'taca_ai_core', $e->getMessage() );
			}
			if ( ! is_wp_error( $text ) && '' !== trim( (string) $text ) ) {
				return trim( (string) $text );
			}
			if ( ! self::own_key_configured() ) {
				return new WP_Error( 'taca_ai', __( 'Penyedia AI yang diatur di WordPress mengembalikan error. Saran lokal dipakai sebagai gantinya.', 'tirtasadewa-ai-content-assistant' ) );
			}
			// Fall through to the own-key endpoint below.
		}
		$s = array_merge( TACA_Settings::get(), array_filter( (array) $override, static function ( $v ) { return '' !== trim( (string) $v ); } ) );
		if ( ! self::endpoint_ok( $s['base_url'] ) ) {
			return new WP_Error( 'taca_ai_endpoint', __( 'Endpoint harus URL HTTPS yang valid (http hanya untuk localhost).', 'tirtasadewa-ai-content-assistant' ) );
		}
		$url = trailingslashit( $s['base_url'] ) . 'chat/completions';
		$body = array(
			'model' => $s['model'],
			'temperature' => isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.7,
			'messages' => array( array( 'role' => 'system', 'content' => $system ), array( 'role' => 'user', 'content' => $user ) ),
		);
		if ( ! empty( $opts['max_tokens'] ) ) { $body['max_tokens'] = max( 64, min( 8000, (int) $opts['max_tokens'] ) ); }
		$res = wp_remote_post( $url, array(
			'timeout' => isset( $opts['timeout'] ) ? max( 10, min( 300, (int) $opts['timeout'] ) ) : 60,
			'headers' => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $s['api_key'] ),
			'body' => wp_json_encode( $body ),
		) );
		if ( is_wp_error( $res ) ) {
			// Pesan galat transport tanpa membocorkan kunci/URL berkredensial.
			return new WP_Error( 'taca_ai_transport', __( 'Tidak bisa menjangkau endpoint AI Anda. Periksa URL endpoint dan koneksi server.', 'tirtasadewa-ai-content-assistant' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$content = $data['choices'][0]['message']['content'] ?? '';
		if ( is_array( $content ) ) { // sebagian penyedia mengembalikan part array
			$content = implode( '', array_map( static function ( $p ) { return is_array( $p ) ? (string) ( $p['text'] ?? '' ) : (string) $p; }, $content ) );
		}
		if ( 200 !== $code || '' === trim( (string) $content ) ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'taca_ai', sprintf( __( 'Penyedia AI Anda mengembalikan error (HTTP %d). Periksa endpoint, model, dan API key Anda.', 'tirtasadewa-ai-content-assistant' ), $code ) );
		}
		return trim( (string) $content );
	}
	/** Tes koneksi dari halaman pengaturan (nonce+capability di pemanggil). */
	public static function test( $override = array() ) {
		$r = self::complete( 'Reply with exactly: OK', 'Ping', $override );
		if ( is_wp_error( $r ) ) { return $r; }
		return true;
	}
}
