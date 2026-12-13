<?php
/**
 * A webhook in another API version than the plugin's is applied as usual,
 * and leaves an error row a merchant with logging off can still read.
 *
 * @package XPayEG_For_WooCommerce
 */

class WebhookApiVersionTest extends XPayEG_Integration_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->configure_gateway(
			array(
				'debug' => 'no',
				'mode'  => 'test',
			)
		);
		XPayEG_Logger::init();
	}

	/** @param array $event Verified event envelope. */
	private function note( array $event ): void {
		$method = new ReflectionMethod( 'XPayEG_Webhook_Controller', 'note_api_version' );
		$method->setAccessible( true );
		$method->invoke( null, $event, 'evt_1' );
	}

	private function rows(): array {
		return XPayEG_Spy_Log_Handler::query( array( 'stage' => 'webhook.api_version_mismatch' ) );
	}

	public function test_an_event_in_another_version_is_logged_with_logging_off(): void {
		$this->note( array( 'api_version' => '2026-12-10' ) );

		$rows = $this->rows();
		$this->assertCount( 1, $rows, 'An endpoint on the wrong version left no trace for support to find.' );
		$this->assertSame( XPayEG_Logger::LEVEL_ERROR, $rows[0]['level'] );
		$this->assertStringContainsString( '2026-12-10', $rows[0]['context'] );
	}

	/**
	 * @dataProvider quiet_versions
	 * @param mixed $version The envelope's api_version.
	 */
	public function test_the_plugins_version_and_undated_events_are_not_flagged( $version ): void {
		$this->note( null === $version ? array() : array( 'api_version' => $version ) );

		$this->assertSame( array(), $this->rows() );
	}

	public function quiet_versions(): array {
		return array(
			'the plugin version'   => array( XPayEG_Constants::API_VERSION ),
			'sent before dating'   => array( '3.1.0' ),
			'no version at all'    => array( null ),
		);
	}
}
