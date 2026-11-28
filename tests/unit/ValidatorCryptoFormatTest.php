<?php
/**
 * Validator, crypto and formatter tests.
 *
 * @package SarZar
 */

/**
 * Covers sanity/freshness checks, secret encryption and fa/en formatting.
 */
class ValidatorCryptoFormatTest extends Sar_Test_Case {

	/**
	 * Basic validation outcomes.
	 */
	public function test_validator_basics() {
		$now  = 1764318000;
		$opts = array(
			'now'        => $now,
			'max_age'    => 1800,
			'sanity_pct' => 15,
		);
		$this->assertTrue( Sar_Validator::check( array( 'value' => 100, 'updated_at' => $now - 60 ), 98, null, $opts )['ok'] );
		$this->assertSame( 'no_value', Sar_Validator::check( array( 'value' => null ), 98, null, $opts )['reason'] );
		$this->assertSame( 'not_positive', Sar_Validator::check( array( 'value' => 0 ), 98, null, $opts )['reason'] );
		$this->assertSame( 'stale_flag', Sar_Validator::check( array( 'value' => 100, 'is_stale' => true ), 98, null, $opts )['reason'] );
		$this->assertSame( 'too_old', Sar_Validator::check( array( 'value' => 100, 'updated_at' => $now - 3600 ), 98, null, $opts )['reason'] );
	}

	/**
	 * A jump above the threshold needs two consecutive confirmations.
	 */
	public function test_sanity_needs_confirmation() {
		$opts  = array(
			'now'        => 1000,
			'sanity_pct' => 15,
		);
		$first = Sar_Validator::check( array( 'value' => 130 ), 100, null, $opts );
		$this->assertFalse( $first['ok'] );
		$this->assertSame( 'sanity', $first['reason'] );
		$this->assertSame( 130, $first['pending']['value'] );

		$second = Sar_Validator::check( array( 'value' => 131 ), 100, $first['pending'], $opts );
		$this->assertTrue( $second['ok'] );
		$this->assertNull( $second['pending'] );

		$other = Sar_Validator::check( array( 'value' => 160 ), 100, $first['pending'], $opts );
		$this->assertFalse( $other['ok'] );
		$this->assertSame( 160, $other['pending']['value'] );

		$this->assertTrue( Sar_Validator::check( array( 'value' => 300 ), 100, null, array( 'sanity_pct' => 0 ) )['ok'] );
	}

	/**
	 * Weekend/holiday tolerance (Tehran time).
	 */
	public function test_weekend_tolerance() {
		$settings = array(
			'max_age'         => 1800,
			'weekend_max_age' => 259200,
			'weekend_days'    => array( 5 ),
			'holidays'        => "1405/01/01\n2026-12-10",
		);
		$friday   = ( new DateTimeImmutable( '2026-11-27 15:00', new DateTimeZone( 'Asia/Tehran' ) ) )->getTimestamp();
		$saturday_early = ( new DateTimeImmutable( '2026-11-28 09:00', new DateTimeZone( 'Asia/Tehran' ) ) )->getTimestamp();
		$saturday_noon  = ( new DateTimeImmutable( '2026-11-28 13:00', new DateTimeZone( 'Asia/Tehran' ) ) )->getTimestamp();
		$nowruz         = ( new DateTimeImmutable( '2026-03-21 12:00', new DateTimeZone( 'Asia/Tehran' ) ) )->getTimestamp();
		$holiday        = ( new DateTimeImmutable( '2026-12-10 12:00', new DateTimeZone( 'Asia/Tehran' ) ) )->getTimestamp();
		$this->assertSame( 259200, Sar_Validator::max_age( $settings, $friday ) );
		$this->assertSame( 259200, Sar_Validator::max_age( $settings, $saturday_early ) );
		$this->assertSame( 1800, Sar_Validator::max_age( $settings, $saturday_noon ) );
		$this->assertSame( 259200, Sar_Validator::max_age( $settings, $nowruz ) );
		$this->assertSame( 259200, Sar_Validator::max_age( $settings, $holiday ) );
		$this->assertSame( '2026-03-21', Sar_Validator::normalize_date( '۱۴۰۵/۰۱/۰۱' ) );
	}

	/**
	 * Crypto round trip with every available method.
	 */
	public function test_crypto_round_trip() {
		$crypto  = new Sar_Crypto( 'key-material' );
		$secret  = 'mh_example_token_not_real_1234';
		$methods = array( 'openssl', 'none' );
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$methods[] = 'sodium';
		}
		foreach ( $methods as $method ) {
			$stored = $crypto->encrypt( $secret, $method );
			$this->assertStringNotContainsString( $secret, $stored, $method );
			$this->assertSame( $secret, $crypto->decrypt( $stored ), $method );
		}
		$this->assertSame( '', $crypto->encrypt( '' ) );
		$this->assertSame( '', ( new Sar_Crypto( 'other-key' ) )->decrypt( $crypto->encrypt( $secret, 'openssl' ) ) );
		$this->assertSame( '', $crypto->decrypt( 'garbage' ) );
		$this->assertSame( '••••••••1234', Sar_Crypto::mask( $secret ) );
		$this->assertSame( '••••••••', Sar_Crypto::mask( 'short' ) );
	}

	/**
	 * The preferred method is sodium when available (WordPress ships sodium_compat).
	 */
	public function test_crypto_method() {
		$this->assertContains( Sar_Crypto::method(), array( 'sodium', 'openssl', 'none' ) );
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$this->assertStringStartsWith( 'sz1:', ( new Sar_Crypto( 'k' ) )->encrypt( 'x' ) );
		}
	}

	/**
	 * Number formatting in Persian and English.
	 */
	public function test_number_formatting() {
		$this->assertSame( '۲۶٬۳۷۶٬۶۰۰', Sar_Format::number( 26376600, array( 'digits' => 'fa' ) ) );
		$this->assertSame( '26,376,600', Sar_Format::number( 26376600, array( 'digits' => 'en' ) ) );
		$this->assertSame( '263,766,000', Sar_Format::number( Sar_Format::convert_unit( 26376600, 'rial' ), array( 'digits' => 'en' ) ) );
		$this->assertSame( '+۲٫۲۴', Sar_Format::number( 2.24, array( 'digits' => 'fa', 'decimals' => 2, 'signed' => true ) ) );
		$this->assertSame( '-1,000', Sar_Format::number( -1000, array( 'digits' => 'en' ) ) );
		$this->assertSame( '1.000', Sar_Format::number( 1000, array( 'digits' => 'en', 'separator' => 'dot' ) ) );
		$this->assertSame( '+2.24%', Sar_Format::percent( 2.24, 'en' ) );
		$this->assertSame( '', Sar_Format::number( null ) );
	}

	/**
	 * Locale-driven defaults.
	 */
	public function test_auto_digits_follow_locale() {
		self::$locale = 'fa_IR';
		$this->assertSame( 'fa', Sar_Format::resolve_digits() );
		$this->assertSame( 'jalali', Sar_Format::resolve_calendar() );
		self::$locale = 'en_US';
		$this->assertSame( 'en', Sar_Format::resolve_digits() );
		$this->assertSame( 'gregorian', Sar_Format::resolve_calendar() );
	}

	/**
	 * Jalali conversion, both directions.
	 */
	public function test_jalali_conversion() {
		$this->assertSame( array( 1405, 9, 7 ), Sar_Jalali::from_gregorian( 2026, 11, 28 ) );
		$this->assertSame( array( 1404, 1, 1 ), Sar_Jalali::from_gregorian( 2025, 3, 21 ) );
		$this->assertSame( array( 1403, 12, 30 ), Sar_Jalali::from_gregorian( 2025, 3, 20 ) );
		$this->assertSame( array( 2026, 11, 28 ), Sar_Jalali::to_gregorian( 1405, 9, 7 ) );
		for ( $ts = strtotime( '2020-01-01' ); $ts < strtotime( '2030-01-01' ); $ts += 37 * DAY_IN_SECONDS ) {
			list( $y, $m, $d ) = array_map( 'intval', explode( '-', gmdate( 'Y-m-d', $ts ) ) );
			list( $jy, $jm, $jd ) = Sar_Jalali::from_gregorian( $y, $m, $d );
			$this->assertSame( array( $y, $m, $d ), Sar_Jalali::to_gregorian( $jy, $jm, $jd ) );
		}
	}

	/**
	 * Date formatting: Jalali with Persian digits, Gregorian with Latin digits.
	 */
	public function test_date_formatting() {
		$ts = ( new DateTimeImmutable( '2026-11-28 13:07', new DateTimeZone( 'Asia/Tehran' ) ) )->getTimestamp();
		$this->assertSame( '۱۴۰۵/۰۹/۰۷ ۱۳:۰۷', Sar_Format::date( $ts, 'datetime', 'jalali', 'fa' ) );
		$this->assertSame( '2026/11/28', Sar_Format::date( $ts, 'date', 'gregorian', 'en' ) );
		$this->assertSame( '13:07', Sar_Format::date( $ts, 'time', 'jalali', 'en' ) );
		$this->assertSame( '7 Azar 1405', Sar_Jalali::format( 'j F Y', $ts, new DateTimeZone( 'Asia/Tehran' ) ) );
		$this->assertSame( 'just now', Sar_Format::relative( 1000, 1010 ) );
		$this->assertSame( '5 minutes ago', Sar_Format::relative( 1000, 1300 ) );
	}
}
