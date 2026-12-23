<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class TACA_Local_Engine {
	public static function plain( $html ) { return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $html ) ) ); }
	public static function excerpt( $content, $words = 30 ) {
		$t = self::plain( $content ); if ( '' === $t ) { return ''; }
		return wp_trim_words( $t, $words, '…' );
	}
	public static function meta( $title, $content ) {
		$t = self::plain( $content );
		if ( '' === $t ) { $t = self::plain( $title ); }
		if ( mb_strlen( $t ) > 155 ) { $cut = mb_substr( $t, 0, 152 ); $sp = mb_strrpos( $cut, ' ' ); if ( false !== $sp && $sp > 100 ) { $cut = mb_substr( $cut, 0, $sp ); } $t = rtrim( $cut, " .,;:" ) . '…'; }
		return $t;
	}
	public static function titles( $title, $content ) {
		$base = self::plain( $title ); if ( '' === $base ) { $base = self::excerpt( $content, 8 ); }
		if ( '' === $base ) { return array(); }
		return array(
			$base,
			/* translators: %s: post title. */
			sprintf( __( '%s: A Practical Guide', 'tirtasadewa-ai-content-assistant' ), $base ),
			/* translators: %s: post title. */
			sprintf( __( 'How to Get Started with %s', 'tirtasadewa-ai-content-assistant' ), $base ),
			/* translators: %s: post title. */
			sprintf( __( '%s Explained Simply', 'tirtasadewa-ai-content-assistant' ), $base ),
		);
	}
	public static function alt( $title, $filename = '' ) {
		$t = self::plain( $title );
		if ( '' === $t && '' !== $filename ) { $t = ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $filename, PATHINFO_FILENAME ) ) ); }
		return $t;
	}
}
