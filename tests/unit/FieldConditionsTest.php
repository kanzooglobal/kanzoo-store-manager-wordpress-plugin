<?php
/**
 * Conditions that decide whether a custom field is shown.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldConditions;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use PHPUnit\Framework\TestCase;

/**
 * The browser and the server both decide which fields a product's conditions
 * hide, and a field that is hidden is neither required nor written. If the two
 * disagreed, a person could be asked to fill in a field they cannot see, or a
 * value they typed could be dropped. These tests pin the server's reading of
 * every operator to ACF's, which the browser follows too.
 */
final class FieldConditionsTest extends TestCase {

	/**
	 * One rule.
	 *
	 * @param string $operator ACF operator.
	 * @param string $value    Rule value.
	 */
	private function rule( string $operator, string $value = '' ): array {
		return array(
			'field'    => 'other',
			'operator' => $operator,
			'value'    => $value,
		);
	}

	/**
	 * Each operator, read the way ACF reads it.
	 *
	 * @return array<string, array{0: string, 1: string, 2: mixed, 3: bool}>
	 */
	public function operators(): array {
		return array(
			'equal text'                       => array( '==', 'oak', 'oak', true ),
			'unequal text'                     => array( '==', 'oak', 'ash', false ),
			'a switched-on toggle equals 1'    => array( '==', '1', true, true ),
			'a switched-off toggle is not 1'   => array( '==', '1', false, false ),
			'a switched-off toggle is not 1 !' => array( '!=', '1', false, true ),
			'a list equals a value it holds'   => array( '==', 'red', array( 'red', 'blue' ), true ),
			'a list lacks a value'             => array( '!=', 'green', array( 'red', 'blue' ), true ),
			'empty text is empty'              => array( '==empty', '', '', true ),
			'a switched-off toggle is empty'   => array( '==empty', '', false, true ),
			'zero typed is a value'            => array( '!=empty', '', '0', true ),
			'an empty list is empty'           => array( '==empty', '', array(), true ),
			'text contains'                    => array( '==contains', 'wool', 'merino wool', true ),
			'text does not contain'            => array( '!=contains', 'silk', 'merino wool', true ),
			'a list contains exactly'          => array( '==contains', 're', array( 'red' ), false ),
			'a pattern ignores case'           => array( '==pattern', '^OAK', 'oak table', true ),
			'a pattern that does not match'    => array( '==pattern', '^ash', 'oak table', false ),
			'less than'                        => array( '<', '10', '9.5', true ),
			'not a number is never less'       => array( '<', '10', 'nine', false ),
			'empty is never greater'           => array( '>', '0', '', false ),
			'greater than'                     => array( '>', '2', '3', true ),
			'a list counts its choices'        => array( '>', '1', array( 'a', 'b' ), true ),
		);
	}

	/**
	 * Each operator gives ACF's answer.
	 *
	 * @dataProvider operators
	 *
	 * @param string $operator ACF operator.
	 * @param string $expected Rule value.
	 * @param mixed  $value    The other field's value.
	 * @param bool   $holds    Whether the rule should hold.
	 */
	public function test_each_operator_reads_as_acf_reads_it( string $operator, string $expected, $value, bool $holds ): void {
		$this->assertSame( $holds, FieldConditions::matches( $this->rule( $operator, $expected ), $value ) );
	}

	/**
	 * Any group of rules may show the field; every rule in the group must hold.
	 */
	public function test_groups_are_alternatives_and_rules_within_them_all_hold(): void {
		$conditional = array(
			array(
				array(
					'field'    => 'kind',
					'operator' => '==',
					'value'    => 'wood',
				),
				array(
					'field'    => 'finished',
					'operator' => '==',
					'value'    => '1',
				),
			),
			array(
				array(
					'field'    => 'kind',
					'operator' => '==',
					'value'    => 'stone',
				),
			),
		);

		$values = static fn ( array $held ) => static fn ( string $key ) => $held[ $key ] ?? '';

		$this->assertTrue(
			FieldConditions::shows(
				$conditional,
				$values(
					array(
						'kind'     => 'wood',
						'finished' => true,
					)
				)
			)
		);
		$this->assertFalse(
			FieldConditions::shows(
				$conditional,
				$values(
					array(
						'kind'     => 'wood',
						'finished' => false,
					)
				)
			)
		);
		$this->assertTrue( FieldConditions::shows( $conditional, $values( array( 'kind' => 'stone' ) ) ) );
		$this->assertFalse( FieldConditions::shows( $conditional, $values( array() ) ) );
		$this->assertTrue( FieldConditions::shows( array(), $values( array() ) ), 'No rules means always shown.' );
	}

	/**
	 * Rules the portal cannot read are dropped whole, so the field shows.
	 *
	 * Following part of a set of rules could hide a field in exactly the case
	 * the rule it skipped would have shown it.
	 */
	public function test_rules_that_cannot_be_read_leave_the_field_always_shown(): void {
		$good = array(
			'field'    => 'kind',
			'operator' => '==',
			'value'    => 'wood',
		);

		$unreadable = array(
			'an operator the portal cannot follow' => array(
				array(
					$good,
					array(
						'field'    => 'kind',
						'operator' => '===',
						'value'    => 'x',
					),
				),
			),
			'a rule with no field'                 => array(
				array(
					$good,
					array(
						'operator' => '==',
						'value'    => 'x',
					),
				),
			),
			'an empty group'                       => array( array( $good ), array() ),
			'a pattern that does not compile'      => array(
				array(
					array(
						'field'    => 'kind',
						'operator' => '==pattern',
						'value'    => '(',
					),
				),
			),
			'a value that is a list'               => array(
				array(
					array(
						'field'    => 'kind',
						'operator' => '==',
						'value'    => array( 'x' ),
					),
				),
			),
			'not a list at all'                    => 'kind == wood',
		);

		foreach ( $unreadable as $case => $conditional ) {
			$this->assertSame( array(), FieldConditions::normalize( $conditional ), $case );
		}

		$this->assertSame( array( array( $good ) ), FieldConditions::normalize( array( array( $good ) ) ) );

		$definition = FieldDefinition::from_array(
			array(
				'key'         => 'grain',
				'conditional' => array(
					array(
						array(
							'field'    => 'kind',
							'operator' => 'nonsense',
							'value'    => '',
						),
					),
				),
			)
		);

		$this->assertSame( array(), $definition->get( 'conditional' ), 'A definition never carries rules nobody can follow.' );
	}
}
