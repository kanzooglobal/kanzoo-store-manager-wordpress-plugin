<?php
/**
 * The Diagnostics tab's field check.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Diagnostics\FieldCheck;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;

/**
 * On staging, approved fields were missing from the product editor, and
 * finding out why took a developer with WP-CLI. The field check answers the
 * same question from the Diagnostics tab: for each ACF field on a product,
 * whether the portal shows it and, when not, the first reason why. It says
 * whether a field holds anything, never what.
 */
final class FieldCheckTest extends TestCase {

	/**
	 * The product every test checks.
	 */
	private const PRODUCT_ID = 2219;

	/**
	 * A field, with anything the test does not care about filled in.
	 *
	 * @param string               $name  Field name.
	 * @param array<string, mixed> $extra Anything else to set.
	 *
	 * @return array<string, mixed>
	 */
	private function field( string $name, array $extra = array() ): array {
		return array_merge(
			array(
				'key'   => 'field_' . $name,
				'name'  => $name,
				'label' => ucfirst( str_replace( '_', ' ', $name ) ),
				'type'  => 'text',
			),
			$extra
		);
	}

	/**
	 * A group.
	 *
	 * @param string                           $key    Group key.
	 * @param string                           $title  Title.
	 * @param array<int, array<string, mixed>> $rules  Rules that must all hold.
	 * @param array<int, array<string, mixed>> $fields Fields.
	 */
	private function add_group( string $key, string $title, array $rules, array $fields ): void {
		\ACF_Test_State::$groups[] = array(
			'key'      => $key,
			'title'    => $title,
			'location' => array( $rules ),
			'fields'   => $fields,
		);
	}

	/**
	 * A product, and a site with a field of every kind the check tells apart.
	 */
	protected function setUp(): void {
		parent::setUp();

		\WC_Test_State::reset();
		\ACF_Test_State::reset();
		Settings::flush();

		\WC_Test_State::$products[ self::PRODUCT_ID ] = new \WC_Product_Simple( self::PRODUCT_ID );
		\ACF_Test_State::$post_types                  = array( self::PRODUCT_ID => 'product' );

		$product = array(
			'param' => 'post_type',
			'value' => 'product',
		);

		$this->add_group(
			'group_details',
			'Details',
			array( $product ),
			array(
				$this->field( 'sub_title' ),
				$this->field( 'waiting' ),
				$this->field( 'retired' ),
				$this->field( '_code' ),
				$this->field( 'gallery_rows', array( 'type' => 'repeater' ) ),
				$this->field( 'layout', array( 'type' => 'tab' ) ),
				$this->field( 'copied', array( '_clone' => 'field_source' ) ),
				$this->field(
					'engraving',
					array(
						'conditional_logic' => array(
							array(
								array(
									'field'    => 'field_waiting',
									'operator' => '==',
									'value'    => 'yes',
								),
							),
						),
					)
				),
			)
		);
		$this->add_group(
			'group_front',
			'Front end',
			array(
				$product,
				array(
					'param'    => 'current_user',
					'operator' => '==',
					'value'    => 'viewing_front',
				),
			),
			array( $this->field( 'front_note' ) )
		);
		$this->add_group(
			'group_marketing',
			'Marketing',
			array( $product ),
			array( $this->field( 'sub_title', array( 'key' => 'field_tagline' ) ) )
		);
		$this->add_group(
			'group_blog',
			'Blog posts',
			array(
				array(
					'param' => 'post_type',
					'value' => 'post',
				),
			),
			array( $this->field( 'byline' ) )
		);

		acf_test_approve(
			array( 'field_sub_title', 'field_tagline', 'field__code', 'field_gallery_rows', 'field_front_note', 'field_engraving', 'field_gone' ),
			array( 'field_retired' => array( 'enabled' => false ) )
		);

		\WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'sub_title' => 'A secret subtitle' );
	}

	/**
	 * Run the check.
	 *
	 * @return array<string, mixed>
	 */
	private function check(): array {
		$registry = new FieldRegistry();

		$registry->add_provider( new AcfFieldProvider() );

		$report = ( new FieldCheck( $registry ) )->run( self::PRODUCT_ID );

		$this->assertIsArray( $report );

		return $report;
	}

	/**
	 * Each field gets the first reason the portal does not show it.
	 */
	public function test_each_field_gets_its_reason(): void {
		$report = $this->check();
		$rows   = array_column( $report['fields'], null, 'key' );

		$this->assertTrue( $rows['field_sub_title']['shown'] );
		$this->assertSame( '', $rows['field_sub_title']['reason'] );
		$this->assertStringContainsString( 'repeater', $rows['field_gallery_rows']['reason'] );
		$this->assertStringContainsString( 'clone field', $rows['field_copied']['reason'], 'A cloned text field is not said to be of a kind the portal cannot edit.' );
		$this->assertStringContainsString( '_code', $rows['field__code']['reason'] );
		$this->assertSame( 'Not switched on on the Extra fields page yet.', $rows['field_waiting']['reason'] );
		$this->assertSame( 'no', $rows['field_waiting']['approved'] );
		$this->assertSame( 'Switched off on the Extra fields page.', $rows['field_retired']['reason'] );
		$this->assertSame( 'off', $rows['field_retired']['approved'] );
		$this->assertSame( 'Its group does not apply to this product. This rule does not hold: Current User is Viewing front end.', $rows['field_front_note']['reason'] );
		$this->assertStringContainsString( 'Another switched-on field with the name “sub_title”', $rows['field_tagline']['reason'] );
		$this->assertSame( 'Its conditions in ACF hide it on this product.', $rows['field_engraving']['reason'] );
		$this->assertArrayNotHasKey( 'field_layout', $rows, 'A tab only arranges the form.' );
		$this->assertArrayNotHasKey( 'field_byline', $rows, 'A group for blog posts is not this check\'s business.' );
		$this->assertSame( array( 'field_gone' ), $report['notLoaded'] );
		$this->assertSame( array( 'sub_title' ), $report['shown'] );
		$this->assertSame( 'Simple product', $report['product']['typeName'] );
	}

	/**
	 * The check says whether a field holds anything, and never what.
	 */
	public function test_it_never_returns_a_value(): void {
		$report = $this->check();
		$rows   = array_column( $report['fields'], null, 'key' );

		$this->assertSame( 'value', $rows['field_sub_title']['stored'] );
		$this->assertSame( 'empty', $rows['field_waiting']['stored'] );
		$this->assertStringNotContainsString( 'A secret subtitle', (string) wp_json_encode( $report ) );
	}

	/**
	 * Groups are listed with where they apply, and why not when they do not.
	 */
	public function test_groups_say_where_they_apply(): void {
		$groups = array_column( $this->check()['groups'], null, 'key' );

		$this->assertTrue( $groups['group_details']['applies'] );
		$this->assertFalse( $groups['group_front']['applies'] );
		$this->assertSame( 'Current User is Viewing front end', $groups['group_front']['stopper'] );
		$this->assertArrayNotHasKey( 'group_blog', $groups );
	}

	/**
	 * A back-end group shows, as it does in the portal, and the answer ACF is
	 * given is taken back afterwards.
	 */
	public function test_the_portal_counts_as_the_back_end(): void {
		\ACF_Test_State::$groups[1]['location'][0][1]['value'] = 'viewing_back';

		$rows = array_column( $this->check()['fields'], null, 'key' );

		$this->assertTrue( $rows['field_front_note']['shown'] );
		$this->assertSame( array(), array_values( $GLOBALS['kzsm_test_filters']['acf/location/match_rule/type=current_user'] ?? array() ) );
	}

	/**
	 * On a variation, groups meant for products are left out, and a group
	 * that depends on the signed-in person's role is pointed out, since the
	 * check answers for the administrator asking.
	 */
	public function test_a_variation_is_checked_against_its_own_groups(): void {
		\WC_Test_State::$products[2220] = new \WC_Product_Variation( 2220 );
		\ACF_Test_State::$post_types    = array(
			self::PRODUCT_ID => 'product',
			2220             => 'product_variation',
		);

		$this->add_group(
			'group_variation',
			'Variation details',
			array(
				array(
					'param' => 'post_type',
					'value' => 'product_variation',
				),
				array(
					'param' => 'current_user_role',
					'value' => 'administrator',
				),
			),
			array( $this->field( 'batch' ) )
		);

		$registry = new FieldRegistry();

		$registry->add_provider( new AcfFieldProvider() );

		$report = ( new FieldCheck( $registry ) )->run( 2220 );

		$this->assertSame( array( 'group_variation' ), array_column( $report['groups'], 'key' ) );
		$this->assertSame( array( 'Variation details' ), $report['byRole'] );
		$this->assertSame( 'Variation', $report['product']['typeName'] );
	}

	/**
	 * Only products and variations are checked.
	 */
	public function test_anything_else_is_not_checked(): void {
		$this->assertNull( ( new FieldCheck( new FieldRegistry() ) )->run( 4040 ) );
	}
}
