<?php
/**
 * Where an ACF field group applies, in words.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Integrations\Acf\AcfLocationText;
use PHPUnit\Framework\TestCase;

/**
 * The Extra fields page listed a group's fields without saying where the group
 * applies, so a field could be approved and then appear on no product the
 * administrator tried. On staging, a group whose rule never holds for a
 * product took a developer with WP-CLI to find. The page now says where each
 * group applies and, when a rule keeps it out of the portal on every product,
 * which rule.
 */
final class AcfLocationTextTest extends TestCase {

	/**
	 * Start each test with an empty ACF.
	 */
	protected function setUp(): void {
		parent::setUp();

		\ACF_Test_State::reset();
	}

	/**
	 * A rule.
	 *
	 * @param string $param    What it looks at.
	 * @param string $value    Value.
	 * @param string $operator Operator.
	 *
	 * @return array<string, string>
	 */
	private function rule( string $param, string $value, string $operator = '==' ): array {
		return array(
			'param'    => $param,
			'operator' => $operator,
			'value'    => $value,
		);
	}

	/**
	 * Rules are said with ACF's own names, "and" within a set, "or" between.
	 */
	public function test_rules_are_said_in_acfs_words(): void {
		$this->assertSame(
			'Post Type is Product and Current User is Viewing back end; or Post Type is not Post',
			AcfLocationText::describe(
				array(
					array( $this->rule( 'post_type', 'product' ), $this->rule( 'current_user', 'viewing_back' ) ),
					array( $this->rule( 'post_type', 'post', '!=' ) ),
				)
			)
		);
	}

	/**
	 * Values ACF lists in groups are found, and a rule ACF has no name for
	 * is still said, not dropped.
	 */
	public function test_grouped_values_and_unknown_rules(): void {
		$this->assertSame( 'Post Template is Default Template', AcfLocationText::rule_text( $this->rule( 'post_template', 'default' ) ) );
		$this->assertSame( 'Shop Region is north', AcfLocationText::rule_text( $this->rule( 'shop_region', 'north' ) ) );
		$this->assertSame( '', AcfLocationText::describe( array() ) );
	}

	/**
	 * A group whose every rule set fails in the portal is named, with the rule.
	 *
	 * Products have no templates, so "Post Template is Default Template" never
	 * holds for one; and the portal is the back end, so a front-end-only group
	 * never shows there.
	 */
	public function test_a_group_that_can_never_appear_is_named(): void {
		$product = $this->rule( 'post_type', 'product' );

		$this->assertSame(
			'Post Template is Default Template',
			AcfLocationText::never_in_portal( array( array( $product, $this->rule( 'post_template', 'default' ) ) ), array( 'product' ) )
		);
		$this->assertSame(
			'Current User is Viewing front end',
			AcfLocationText::never_in_portal( array( array( $product, $this->rule( 'current_user', 'viewing_front' ) ) ), array( 'product' ) )
		);
	}

	/**
	 * Anything that could hold somewhere is left alone.
	 *
	 * A back-end group appears; a group with one rule set that could hold
	 * appears through it; and a rule that depends on the product, such as its
	 * category, is the product's business, not a reason to say "never".
	 */
	public function test_a_group_that_can_appear_is_not_named(): void {
		$product = $this->rule( 'post_type', 'product' );

		$this->assertSame( '', AcfLocationText::never_in_portal( array( array( $product, $this->rule( 'current_user', 'viewing_back' ) ) ), array( 'product' ) ) );
		$this->assertSame( '', AcfLocationText::never_in_portal( array( array( $product, $this->rule( 'current_user', 'viewing_back', '!=' ) ), array( $product ) ), array( 'product' ) ) );
		$this->assertSame( '', AcfLocationText::never_in_portal( array( array( $product, $this->rule( 'post_taxonomy', 'product_cat:shoes' ) ) ), array( 'product' ) ) );
		$this->assertSame( '', AcfLocationText::never_in_portal( array( array( $product ) ), array() ), 'Not attached to products at all: not this page\'s question.' );
	}

	/**
	 * The back-end answer is hooked into ACF only while the question is asked.
	 */
	public function test_the_back_end_answer_is_not_left_hooked(): void {
		AcfLocationText::never_in_portal( array( array( $this->rule( 'current_user', 'viewing_front' ) ) ), array( 'product' ) );

		$this->assertSame( array(), array_values( $GLOBALS['kzsm_test_filters']['acf/location/match_rule/type=current_user'] ?? array() ) );
	}

	/**
	 * The Extra fields page gets both answers for every group it lists.
	 */
	public function test_the_extra_fields_page_is_told(): void {
		\ACF_Test_State::$groups = array(
			array(
				'key'      => 'group_front',
				'title'    => 'Front end',
				'location' => array( array( $this->rule( 'post_type', 'product' ), $this->rule( 'current_user', 'viewing_front' ) ) ),
				'fields'   => array(
					array(
						'key'   => 'field_front_note',
						'name'  => 'front_note',
						'label' => 'Front note',
						'type'  => 'text',
					),
				),
			),
			array(
				'key'      => 'group_all',
				'title'    => 'All products',
				'location' => array( array( $this->rule( 'post_type', 'product' ) ) ),
				'fields'   => array(
					array(
						'key'   => 'field_sub_title',
						'name'  => 'sub_title',
						'label' => 'Sub-title',
						'type'  => 'text',
					),
				),
			),
		);

		$groups = array_column( ( new AcfFieldProvider() )->discover(), null, 'key' );

		$this->assertSame( 'Post Type is Product and Current User is Viewing front end', $groups['group_front']['where'] );
		$this->assertSame( 'Current User is Viewing front end', $groups['group_front']['never'] );
		$this->assertSame( 'Post Type is Product', $groups['group_all']['where'] );
		$this->assertSame( '', $groups['group_all']['never'] );
	}
}
