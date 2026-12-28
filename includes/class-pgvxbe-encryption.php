<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Encryption {

	public static function encrypt( $plaintext ) {
		if ( '' === $plaintext || null === $plaintext ) {
			return '';
		}

		$key = self::get_key();
		$iv  = openssl_random_pseudo_bytes( 16 );
		$enc = openssl_encrypt( $plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $enc ) {
			return '';
		}

		return base64_encode( $iv . $enc );
	}

	public static function decrypt( $ciphertext ) {
		if ( '' === $ciphertext || null === $ciphertext ) {
			return '';
		}

		$raw = base64_decode( $ciphertext, true );
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}

		$key = self::get_key();
		$iv  = substr( $raw, 0, 16 );
		$enc = substr( $raw, 16 );
		$dec = openssl_decrypt( $enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		return false === $dec ? '' : $dec;
	}

	private static function get_key() {
		$key = get_option( 'pgvxbe_encryption_key', '' );
		if ( ! $key ) {
			$key = wp_generate_password( 32, true, true );
			update_option( 'pgvxbe_encryption_key', $key );
		}
		return hash( 'sha256', $key, true );
	}
}
