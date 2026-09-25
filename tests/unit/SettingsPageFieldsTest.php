<?php
/**
 * Saving the extra fields table.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Admin\SettingsPage;
use Kanzoo\StoreManager\Plugin;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * The extra fields table shows a few of the things a field can hold. Saving
 * the tab used to rebuild every row from only those, so anything set another
 * way — a description, a required flag, rules, permissions — was reset to its
 * default without a word, and a field meant for variations moved back to the
 * product.
 */
final class SettingsPageFieldsTest extends TestCase {

	/**
	 * Start with one extra field that carries more than the table shows.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Settings::flush();

		WC_Test_State::$options[ Settings::OPTION ] = array(
			'custom_fields' => array(
				array(
					'key'         => 'batch',
					'label'       => 'Batch',
					'type'        => 'number',
					'section'     => 'additional_content',
					'scope'       => 'variation',
					'readonly'    => true,
					'required'    => true,
					'description' => 'Printed on the label.',
					'placeholder' => 'e.g. 12',
					'validation'  => array( 'min' => 1 ),
					'permissions' => array( 'manage_woocommerce' ),
				),
			),
		);
	}

	/**
	 * Clear the settings cache between tests.
	 */
	protected function tearDown(): void {
		Settings::flush();

		parent::tearDown();
	}

	/**
	 * Save the extra fields table as the form would submit it.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows as submitted.
	 *
	 * @return array<int, array<string, mixed>> Rows as stored.
	 */
	private function save( array $rows ): array {
		$saved = ( new SettingsPage( Plugin::instance() ) )->sanitize(
			array(
				'custom_fields'          => $rows,
				'custom_fields_complete' => '1',
			)
		);

		return $saved['custom_fields'];
	}

	/**
	 * A table the server cut short keeps every stored row.
	 *
	 * PHP stops reading a form at max_input_vars without saying so. Taken as
	 * it arrived, the table would delete every row after the cut. It ends
	 * with a marker, and without the marker nothing in it is changed.
	 */
	public function test_a_table_cut_short_changes_nothing(): void {
		$saved = ( new SettingsPage( Plugin::instance() ) )->sanitize(
			array(
				'custom_fields' => array(
					array(
						'key'   => 'colour',
						'label' => 'Colour',
						'type'  => 'text',
					),
				),
			)
		);

		$this->assertSame( array( 'batch' ), array_column( $saved['custom_fields'], 'key' ) );
		$this->assertArrayNotHasKey( 'custom_fields_complete', $saved, 'The marker itself is never stored.' );
	}

	/**
	 * An approval cut part way keeps what was stored for that field, so a
	 * read-only lock is not lost with the half that did not arrive.
	 */
	public function test_an_approval_cut_short_keeps_what_was_stored(): void {
		WC_Test_State::$options[ Settings::OPTION ]['field_approvals'] = array(
			'acf:field_cost' => array(
				'enabled'  => true,
				'readonly' => true,
				'label'    => 'Cost price',
			),
		);
		Settings::flush();

		$saved = ( new SettingsPage( Plugin::instance() ) )->sanitize(
			array(
				'field_approvals' => array(
					'acf:field_cost'   => array( 'enabled' => '1' ),
					'acf:field_colour' => array(
						'enabled'  => '1',
						'complete' => '1',
					),
				),
			)
		);

		$this->assertTrue( $saved['field_approvals']['acf:field_cost']['readonly'] );
		$this->assertSame( 'Cost price', $saved['field_approvals']['acf:field_cost']['label'] );
		$this->assertTrue( $saved['field_approvals']['acf:field_colour']['enabled'], 'A whole entry is still saved.' );
	}

	/**
	 * A setting a filter adds is not written into the stored option by a
	 * save, where it would stay after the code that added it was removed.
	 */
	public function test_a_filtered_setting_is_not_saved(): void {
		$GLOBALS['kzsm_test_filters']['kanzoo_store_manager_settings'][] = static function ( array $settings ): array {
			$settings['custom_fields'][] = array(
				'key'   => 'from_code',
				'label' => 'From code',
				'type'  => 'text',
			);

			return $settings;
		};

		try {
			$saved = ( new SettingsPage( Plugin::instance() ) )->sanitize( array( 'portal_name' => 'Back office' ) );
		} finally {
			unset( $GLOBALS['kzsm_test_filters']['kanzoo_store_manager_settings'] );
		}

		$this->assertSame( array( 'batch' ), array_column( $saved['custom_fields'], 'key' ) );
	}

	/**
	 * What the table does not show survives a save of the table.
	 */
	public function test_what_the_table_does_not_show_is_kept(): void {
		$stored = $this->save(
			array(
				array(
					'key'     => 'batch',
					'label'   => 'Batch number',
					'type'    => 'number',
					'options' => '',
				),
			)
		);

		$this->assertCount( 1, $stored );
		$this->assertSame( 'Batch number', $stored[0]['label'], 'What was changed is changed.' );
		$this->assertSame( 'additional_content', $stored[0]['section'] );
		$this->assertSame( 'variation', $stored[0]['scope'] );
		$this->assertTrue( $stored[0]['readonly'] );
		$this->assertTrue( $stored[0]['required'] );
		$this->assertSame( 'Printed on the label.', $stored[0]['description'] );
		$this->assertSame( 'e.g. 12', $stored[0]['placeholder'] );
		$this->assertSame( array( 'min' => 1 ), $stored[0]['validation'] );
		$this->assertSame( array( 'manage_woocommerce' ), $stored[0]['permissions'] );
	}

	/**
	 * The table's own columns can change what they show, read-only included.
	 *
	 * An unticked box sends nothing, so without its hidden 0 a field could be
	 * made view-only and never made editable again.
	 */
	public function test_the_new_columns_change_what_they_show(): void {
		$stored = $this->save(
			array(
				array(
					'key'      => 'batch',
					'label'    => 'Batch',
					'type'     => 'number',
					'options'  => '',
					'section'  => 'product_details',
					'scope'    => 'product',
					'readonly' => '0',
				),
			)
		);

		$this->assertSame( 'product_details', $stored[0]['section'] );
		$this->assertSame( 'product', $stored[0]['scope'] );
		$this->assertFalse( $stored[0]['readonly'] );
		$this->assertTrue( $stored[0]['required'], 'Still kept: the table has no column for it.' );
	}

	/**
	 * One row of the table, as the screen draws it.
	 *
	 * @param array<string, mixed> $field Stored field.
	 */
	private function row( array $field ): string {
		$method = new \ReflectionMethod( SettingsPage::class, 'render_field_row' );

		$method->setAccessible( true );

		ob_start();
		$method->invoke( new SettingsPage( Plugin::instance() ), 0, $field );

		return (string) ob_get_clean();
	}

	/**
	 * A view-only field can be made editable again from the table.
	 *
	 * An unticked box sends nothing at all, and a merge keeps what is not
	 * sent, so without a 0 sent ahead of it the box could never be cleared.
	 */
	public function test_the_read_only_box_always_sends_an_answer(): void {
		$html = $this->row(
			array(
				'key'      => 'batch',
				'readonly' => true,
			)
		);

		$this->assertMatchesRegularExpression( '/<input type="hidden" name="kzsm_settings\[custom_fields\]\[0\]\[readonly\]" value="0">.*name="kzsm_settings\[custom_fields\]\[0\]\[readonly\]" value="1" checked/s', $html );
	}

	/**
	 * A stored setting the table has no word for is offered as it is.
	 *
	 * Otherwise the first choice would be selected in its place, and saving
	 * the tab would quietly turn it into that.
	 */
	public function test_a_setting_the_table_does_not_list_is_kept_selected(): void {
		$html = $this->row(
			array(
				'key'     => 'batch',
				'type'    => 'datetime',
				'section' => 'artisan_notes',
				'scope'   => 'variation',
			)
		);

		$this->assertMatchesRegularExpression( '/<option value="datetime" selected/', $html );
		$this->assertMatchesRegularExpression( '/<option value="artisan_notes" selected/', $html );
		$this->assertMatchesRegularExpression( '/<option value="variation" selected/', $html );
	}

	/**
	 * A row left without a name is removed, and a new row starts clean.
	 */
	public function test_rows_are_removed_and_added_by_name(): void {
		$stored = $this->save(
			array(
				array(
					'key'   => '',
					'label' => 'Batch',
					'type'  => 'number',
				),
				array(
					'key'   => 'glaze',
					'label' => 'Glaze',
					'type'  => 'text',
				),
			)
		);

		$this->assertSame( array( 'glaze' ), array_column( $stored, 'key' ) );
		$this->assertFalse( $stored[0]['required'] );
		$this->assertSame( 'product', $stored[0]['scope'] );
	}

	/**
	 * One approval row, as the Extra fields page draws it.
	 *
	 * @param array<string, mixed>                $field     Discovered field.
	 * @param array<string, array<string, mixed>> $approvals Stored decisions.
	 */
	private function approval_row( array $field, array $approvals ): string {
		$method = new \ReflectionMethod( SettingsPage::class, 'render_approval_row' );

		$method->setAccessible( true );

		ob_start();
		$method->invoke( new SettingsPage( Plugin::instance() ), 'kzsm_settings[field_approvals]', $field, $approvals, 'Details' );

		return (string) ob_get_clean();
	}

	/**
	 * A switched-on field the portal could not load says so, in words.
	 *
	 * The page runs inside wp-admin, where the field is loaded, so without the
	 * portal's note it looked approved and working when it was neither.
	 */
	public function test_a_field_the_portal_could_not_load_is_flagged(): void {
		$field = array(
			'id'        => 'acf:field_care',
			'name'      => 'care',
			'label'     => 'Care',
			'type'      => 'text',
			'supported' => true,
		);
		$on    = array(
			'acf:field_care' => array(
				'enabled'  => true,
				'label'    => '',
				'section'  => '',
				'order'    => null,
				'readonly' => false,
			),
		);

		\WC_Test_State::$options['kzsm_fields_not_loaded'] = array( 'acf:field_care' );

		$this->assertStringContainsString( 'loads this field only inside the WordPress admin', $this->approval_row( $field, $on ) );
		$this->assertStringNotContainsString( 'loads this field only inside the WordPress admin', $this->approval_row( $field, array() ), 'Not flagged while it is switched off.' );

		unset( \WC_Test_State::$options['kzsm_fields_not_loaded'] );

		$this->assertStringNotContainsString( 'loads this field only inside the WordPress admin', $this->approval_row( $field, $on ) );
	}

	/**
	 * A field that shares its name with another one names the other.
	 */
	public function test_a_field_sharing_its_name_names_the_other(): void {
		$row = $this->approval_row(
			array(
				'id'         => 'acf:field_a',
				'name'       => 'subtitle',
				'label'      => 'Subtitle',
				'type'       => 'text',
				'supported'  => true,
				'sharesName' => array( 'Marketing › Tagline' ),
			),
			array()
		);

		$this->assertStringContainsString( 'Marketing › Tagline', $row );
		$this->assertStringContainsString( 'only one of them can appear', $row );
	}
}
