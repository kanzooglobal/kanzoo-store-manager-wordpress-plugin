<?php
/**
 * Advanced Custom Fields integration.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Integrations\Acf;

use Kanzoo\StoreManager\Fields\DiscoversFieldsInterface;
use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Fields\FieldConditions;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\ReservedKeys;

defined( 'ABSPATH' ) || exit;

/**
 * Offers the ACF fields attached to a product, read and written through ACF.
 *
 * Two decisions shape this class.
 *
 * It reads and writes through ACF's own functions rather than touching the meta
 * table. ACF stores a value in one row and a pointer to the field's key in
 * another, and a value written without its pointer is invisible to ACF
 * afterwards. `update_field()` keeps the pair consistent; `update_post_meta()`
 * does not.
 *
 * It offers only the field types it can faithfully render and round-trip.
 * A repeater, a flexible content area, a relationship, a post object, a
 * taxonomy field or a clone all hold structure that a text box cannot
 * represent, and saving a flat value over one of them destroys what was there.
 * Those fields are left out entirely, which means a store manager edits them
 * nowhere rather than editing them wrongly here. That is the whole point of the
 * provider contract: a field a provider cannot write safely is not offered.
 *
 * And it offers nothing on its own authority. A field being attached to
 * products tells this class that somebody wanted it stored on a product, not
 * that the shop floor should edit it — a wholesale cost or a feed's sync flag
 * is attached to products too. Every field it finds goes to the registry, which
 * shows it only once an administrator has approved it by its ACF key.
 */
final class AcfFieldProvider implements DiscoversFieldsInterface {

	/**
	 * ACF field types this provider can render, mapped to the portal's types.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_MAP = array(
		'text'             => 'text',
		'textarea'         => 'textarea',
		'number'           => 'number',
		'range'            => 'number',
		'email'            => 'email',
		'url'              => 'url',
		'wysiwyg'          => 'richtext',
		'select'           => 'select',
		'radio'            => 'radio',
		'button_group'     => 'radio',
		'checkbox'         => 'checkbox_group',
		'true_false'       => 'toggle',
		'date_picker'      => 'date',
		'date_time_picker' => 'datetime',
		'time_picker'      => 'text',
		'color_picker'     => 'text',
		'oembed'           => 'url',
		'image'            => 'image',
		'gallery'          => 'gallery',
		'file'             => 'file',
	);

	/**
	 * ACF types that only arrange a form and hold no value of their own.
	 *
	 * Left out of discovery altogether: listing a tab as "unsupported" would
	 * tell an administrator that something of theirs is missing when nothing is.
	 *
	 * @var array<int, string>
	 */
	private const LAYOUT_TYPES = array( 'tab', 'message', 'accordion' );

	/**
	 * Where the portal records approved fields ACF does not load for it.
	 *
	 * The Extra fields page runs inside wp-admin and the portal does not, and a
	 * field group a theme registers only for the admin exists on one and not
	 * the other. From inside wp-admin nothing looks wrong, so the portal notes
	 * what it could not find and the page reads the note.
	 */
	public const UNLOADED_OPTION = 'kzsm_fields_not_loaded';

	/**
	 * Whether this request has already noted what it could not load.
	 *
	 * @var bool
	 */
	private bool $noted = false;

	/**
	 * Why the ACF types this provider refuses are refused, in plain words.
	 *
	 * Refusing is the whole of the handling: a refused field is never shown,
	 * never written, and its stored value is left exactly as it is. There is no
	 * "best effort" fallback to a text box, because a text box saved over a
	 * structure is how the structure is lost.
	 *
	 * @return array<string, string>
	 */
	private static function unsupported_reasons(): array {
		$structure = __( 'Holds several values arranged together, which the portal cannot show without risking what is stored. It stays editable in the WordPress admin.', 'kanzoo-store-manager' );
		$pointer   = __( 'Points at other content on your site, such as a page, a product or a person. It stays editable in the WordPress admin.', 'kanzoo-store-manager' );

		return array(
			'password'         => __( 'Holds a password or another secret. The portal never shows fields like this to anybody.', 'kanzoo-store-manager' ),
			'repeater'         => $structure,
			'flexible_content' => $structure,
			'group'            => $structure,
			'clone'            => $structure,
			'link'             => $structure,
			'google_map'       => $structure,
			'relationship'     => $pointer,
			'post_object'      => $pointer,
			'page_link'        => $pointer,
			'taxonomy'         => $pointer,
			'user'             => $pointer,
		);
	}

	/**
	 * Why a field of this type cannot be offered, or '' when it can.
	 *
	 * @param string $type ACF field type.
	 */
	public static function unsupported_reason( string $type ): string {
		if ( isset( self::TYPE_MAP[ $type ] ) ) {
			return '';
		}

		$reasons = self::unsupported_reasons();

		if ( isset( $reasons[ $type ] ) ) {
			return $reasons[ $type ];
		}

		return sprintf(
			/* translators: %s: the ACF field type, such as icon_picker. */
			__( 'Store Manager cannot edit fields of the “%s” kind in this version. Its value is left untouched and stays editable in the WordPress admin.', 'kanzoo-store-manager' ),
			$type
		);
	}

	/**
	 * ACF types whose value is a list, whatever the control usually is.
	 *
	 * ACF turns a single-value control into a multi-value one with a setting
	 * rather than a different type, and stores the result as an array. The
	 * portal has to follow, or it renders a single control over a list and the
	 * first save writes one value over all of them.
	 *
	 * @var array<string, string>
	 */
	private const MULTIPLE_MAP = array(
		'select' => 'multiselect',
	);

	/**
	 * Every ACF field type this provider can offer.
	 *
	 * Public because the administrator settings screen tells whoever configures
	 * the portal which of their ACF fields will appear in it, and that answer
	 * has to come from here. It used to be a second hand-maintained list, and
	 * the two drifted: a button group worked in the portal while the screen
	 * said it did not.
	 *
	 * @return array<int, string>
	 */
	public static function supported_acf_types(): array {
		return array_keys( self::TYPE_MAP );
	}

	/**
	 * Whether the portal's editor can offer an ACF field type today.
	 *
	 * @param string $type ACF field type.
	 */
	public static function supports_acf_type( string $type ): bool {
		return isset( self::TYPE_MAP[ $type ] );
	}

	/**
	 * ACF's "Current User is Viewing back end" rule, answered for the portal.
	 *
	 * ACF answers it with is_admin(), which is false for every request the
	 * portal makes, so a group limited to the back end was offered on the Extra
	 * fields page, approved, and then never shown. The portal is where the store
	 * is run from, and for the people using it the back end: they edited these
	 * fields in wp-admin before. So while the portal asks ACF which groups apply,
	 * "back end" holds and "front end" does not. Every other rule in the group
	 * still has to hold, and every field in it still needs approval.
	 *
	 * @param mixed $result What ACF decided.
	 * @param mixed $rule   The location rule.
	 *
	 * @return mixed
	 */
	public static function as_back_end( $result, $rule ) {
		$value = is_array( $rule ) ? (string) ( $rule['value'] ?? '' ) : '';

		if ( 'viewing_back' !== $value && 'viewing_front' !== $value ) {
			return $result;
		}

		$holds = 'viewing_back' === $value;

		return '!=' === (string) ( $rule['operator'] ?? '==' ) ? ! $holds : $holds;
	}

	/**
	 * The field groups ACF applies to an object, asked as the portal.
	 *
	 * @param array<string, mixed> $location ACF location arguments.
	 *
	 * @return array<int, mixed>
	 */
	public static function groups_for( array $location ): array {
		add_filter( 'acf/location/match_rule/type=current_user', array( self::class, 'as_back_end' ), 10, 2 );

		try {
			return (array) acf_get_field_groups( $location );
		} finally {
			remove_filter( 'acf/location/match_rule/type=current_user', array( self::class, 'as_back_end' ), 10 );
		}
	}

	/**
	 * Approved fields the portal last found ACF not loading for it.
	 *
	 * @return array<int, string> Approval ids.
	 */
	public static function not_loaded(): array {
		return array_values( array_filter( (array) get_option( self::UNLOADED_OPTION, array() ), 'is_string' ) );
	}

	/**
	 * Note the approved fields ACF does not know in this request.
	 *
	 * Only outside wp-admin, where the portal runs: inside it, a group
	 * registered for the admin alone is loaded, and noting from there would
	 * clear what the portal found. Written only when the list changes.
	 *
	 * @param array<string, mixed> $found Fields found for this object, by ACF key.
	 */
	private function note_unloaded( array $found ): void {
		if ( $this->noted || ( function_exists( 'is_admin' ) && is_admin() ) || ! function_exists( 'acf_get_field' ) ) {
			return;
		}

		$this->noted = true;
		$prefix      = $this->id() . ':';
		$missing     = array();

		foreach ( FieldApprovals::all() as $id => $entry ) {
			if ( ! $entry['enabled'] || 0 !== strpos( $id, $prefix ) ) {
				continue;
			}

			$key = substr( $id, strlen( $prefix ) );

			if ( ! isset( $found[ $key ] ) && ! acf_get_field( $key ) ) {
				$missing[] = $id;
			}
		}

		sort( $missing );

		if ( self::not_loaded() !== $missing ) {
			update_option( self::UNLOADED_OPTION, $missing, false );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'acf';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return function_exists( 'acf_get_field_groups' )
			&& function_exists( 'acf_get_fields' )
			&& function_exists( 'get_field' )
			&& function_exists( 'update_field' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Either `product` or `variation`.
	 *
	 * @return array<int, FieldDefinition>
	 */
	public function get_fields( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		/*
		 * ACF decides which groups apply from the object itself. For a product
		 * that does not exist yet there is nothing to decide from, so it is
		 * asked about the post type instead, which is how ACF's own editor
		 * screen resolves groups for a new post.
		 */
		$location = $object_id > 0
			? array( 'post_id' => $object_id )
			: array( 'post_type' => FieldDefinition::SCOPE_VARIATION === $scope ? 'product_variation' : 'product' );

		$groups = self::groups_for( $location );
		$found  = array();

		foreach ( (array) $groups as $group ) {
			$group_key   = (string) ( $group['key'] ?? '' );
			$group_title = (string) ( $group['title'] ?? '' );

			if ( '' === $group_key ) {
				continue;
			}

			foreach ( (array) acf_get_fields( $group_key ) as $acf_field ) {
				if ( is_array( $acf_field ) && '' !== (string) ( $acf_field['key'] ?? '' ) ) {
					$found[ (string) $acf_field['key'] ] = array( $acf_field, $group_key, $group_title );
				}
			}
		}

		$this->note_unloaded( $found );

		$fields = array();
		$order  = 0;

		foreach ( $found as $entry ) {
			list( $acf_field, $group_key, $group_title ) = $entry;

			if ( ! self::can_offer( $acf_field ) ) {
				continue;
			}

			$conditional = $this->conditions( $acf_field, $found, $scope, $object_id );

			// Hidden whatever the person does here, so there is nothing to show.
			if ( null === $conditional ) {
				continue;
			}

			$definition = $this->to_definition( $acf_field, $group_key, $group_title, $scope, $order, $conditional );

			if ( null !== $definition ) {
				$fields[] = $definition;
				++$order;
			}
		}

		return $fields;
	}

	/**
	 * A field's ACF conditional logic, as rules the editor can follow.
	 *
	 * ACF names the fields its rules depend on by ACF key, which never reaches
	 * the browser, so the rules are rewritten here to use the names the editor
	 * knows the fields by. That is only possible for a field the editor is
	 * showing. A rule about a field it is not showing — one nobody approved, or
	 * one of a kind the portal cannot edit — is decided here instead, against
	 * the value stored on this product, and only the outcome is kept: the
	 * value itself never goes to the browser, and since nobody can change it
	 * in the portal the outcome cannot change while the product is open.
	 *
	 * Returns an empty list when the field is always shown — including when a
	 * rule uses an operator the portal cannot follow or depends on a field
	 * this product does not have, because showing a field ACF would hide is
	 * the safe way to be wrong. Returns null when the rules can never hold for
	 * this product.
	 *
	 * @param array<string, mixed>                                 $acf_field Raw ACF field.
	 * @param array<string, array{0: array, 1: string, 2: string}> $found     Every ACF field this product has, by key.
	 * @param string                                               $scope     Field scope.
	 * @param int                                                  $object_id Product or variation id, or 0 for a new one.
	 *
	 * @return array<int, array<int, array<string, string>>>|null
	 */
	private function conditions( array $acf_field, array $found, string $scope, int $object_id ): ?array {
		$logic = $acf_field['conditional_logic'] ?? 0;

		if ( ! is_array( $logic ) || array() === $logic ) {
			return array();
		}

		$groups = array();

		foreach ( $logic as $rule_group ) {
			if ( ! is_array( $rule_group ) || array() === $rule_group ) {
				return array();
			}

			$rules    = array();
			$possible = true;

			foreach ( $rule_group as $rule ) {
				$operator = is_array( $rule ) ? (string) ( $rule['operator'] ?? '' ) : '';
				$target   = is_array( $rule ) ? (string) ( $rule['field'] ?? '' ) : '';
				$value    = is_array( $rule ) && is_scalar( $rule['value'] ?? '' ) ? (string) ( $rule['value'] ?? '' ) : '';

				if ( ! FieldConditions::supports( $operator ) || ! isset( $found[ $target ] ) ) {
					return array();
				}

				if ( '==pattern' === $operator && ! FieldConditions::is_valid_pattern( $value ) ) {
					return array();
				}

				$controller = $found[ $target ][0];

				if ( $this->is_offered( $controller, $scope ) ) {
					$rules[] = array(
						'field'    => (string) $controller['name'],
						'operator' => $operator,
						'value'    => $value,
					);

					continue;
				}

				$check = array(
					'operator' => $operator,
					'value'    => $value,
				);

				if ( ! FieldConditions::matches( $check, $this->stored_for_rule( $controller, $object_id ) ) ) {
					$possible = false;
				}
			}

			if ( ! $possible ) {
				continue;
			}

			// Every rule in this group was decided here and held.
			if ( array() === $rules ) {
				return array();
			}

			$groups[] = $rules;
		}

		return array() === $groups ? null : $groups;
	}

	/**
	 * Whether a field is one this provider could ever offer.
	 *
	 * A seamless clone copies another group's fields into this one, and ACF
	 * hands them over as if they were this group's own, under composite keys
	 * and marked with `_clone`. Where their values end up depends on the
	 * clone's settings, which this provider does not model, so they are not
	 * offered: a field that stays in the WordPress admin is better than one
	 * that is saved somewhere its theme never reads.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field.
	 */
	private static function can_offer( array $acf_field ): bool {
		return isset( self::TYPE_MAP[ (string) ( $acf_field['type'] ?? '' ) ] ) && empty( $acf_field['_clone'] );
	}

	/**
	 * Whether the editor shows an ACF field on this product.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field.
	 * @param string               $scope     Field scope.
	 */
	private function is_offered( array $acf_field, string $scope ): bool {
		if ( null === $this->to_definition( $acf_field, '', '', $scope, 0, array() ) ) {
			return false;
		}

		$entry = FieldApprovals::entry( FieldApprovals::id( $this->id(), (string) $acf_field['key'] ) );

		return null !== $entry && $entry['enabled'];
	}

	/**
	 * A stored value, in the shape the rules compare, for a field not shown.
	 *
	 * Nothing stored reads as the field's default, as ACF reads it: its
	 * acf_get_value() falls back to default_value. A product being created has
	 * nothing stored, and neither does it once created, since the portal
	 * never writes a field it does not show. Deciding the form on an empty
	 * value while the saved product reads the default would offer a field the
	 * product then does not have, and drop what was typed into it.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field.
	 * @param int                  $object_id Product or variation id, or 0.
	 *
	 * @return mixed
	 */
	private function stored_for_rule( array $acf_field, int $object_id ) {
		$value = $object_id > 0 ? get_field( (string) $acf_field['key'], $object_id, false ) : null;

		if ( null === $value ) {
			$value = $acf_field['default_value'] ?? '';
		}

		if ( 'true_false' === ( $acf_field['type'] ?? '' ) ) {
			return ! empty( $value ) && '0' !== $value;
		}

		return null === $value || false === $value ? '' : $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Finds groups two ways, because either alone misses some. ACF is asked
	 * which groups apply to the product and variation post types, which is how
	 * its own editor decides and cannot disagree with it. But a group attached
	 * only to one category, one product type or one product does not apply to
	 * "a product" in general, so every group's location rules are also read for
	 * anything that points at products. A group this misses is never shown,
	 * which is the safe way to be wrong — but it cannot be approved either, so
	 * the net is cast wide.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function discover(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$found = array();

		$by_type = array(
			FieldDefinition::SCOPE_PRODUCT   => 'product',
			FieldDefinition::SCOPE_VARIATION => 'product_variation',
		);

		foreach ( $by_type as $scope => $post_type ) {
			foreach ( (array) acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				$this->collect_group( $found, $group, $scope );
			}
		}

		// With no arguments ACF returns every group, whatever it is attached to.
		foreach ( (array) acf_get_field_groups() as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( self::scopes_targeted( (array) ( $group['location'] ?? array() ) ) as $scope ) {
				$this->collect_group( $found, $group, $scope );
			}
		}

		$groups = array();
		$listed = array();

		foreach ( $found as $group_key => $entry ) {
			$listed[ $group_key ] = array_filter( (array) acf_get_fields( $entry['group'] ), 'is_array' );
		}

		// Every field any group holds, so a rule about one can be looked up.
		$keys = array();

		foreach ( $listed as $acf_fields ) {
			foreach ( $acf_fields as $acf_field ) {
				$keys[ (string) ( $acf_field['key'] ?? '' ) ] = true;
			}
		}

		foreach ( $found as $group_key => $entry ) {
			$fields = array();

			foreach ( $listed[ $group_key ] as $acf_field ) {
				$type = (string) ( $acf_field['type'] ?? '' );
				$key  = (string) ( $acf_field['key'] ?? '' );

				if ( '' === $key || in_array( $type, self::LAYOUT_TYPES, true ) ) {
					continue;
				}

				$reason = empty( $acf_field['_clone'] )
					? self::unsupported_reason( $type )
					: __( 'Copied into this group from another one by a clone field. It stays editable in the WordPress admin.', 'kanzoo-store-manager' );

				$name = (string) ( $acf_field['name'] ?? '' );

				/*
				 * The portal refuses a name WordPress keeps for itself, such as
				 * one starting with an underscore, so the field could be
				 * approved here and then never appear. It is said here instead.
				 */
				if ( '' === $reason && ReservedKeys::is_reserved( $name ) ) {
					$reason = sprintf(
						/* translators: %s: the field's name in ACF. */
						__( 'Its name, “%s”, starts with an underscore or is one WordPress keeps for its own records, so the portal leaves it alone. Give it another name in ACF to edit it here.', 'kanzoo-store-manager' ),
						$name
					);
				}

				$fields[] = array(
					'id'          => FieldApprovals::id( $this->id(), $key ),
					'name'        => $name,
					'label'       => (string) ( $acf_field['label'] ?? '' ),
					'type'        => $type,
					'supported'   => '' === $reason,
					'reason'      => $reason,
					'required'    => ! empty( $acf_field['required'] ),
					'conditional' => self::conditional_status( $acf_field, $keys ),
				);
			}

			$location = (array) ( $entry['group']['location'] ?? array() );
			$scopes   = array_keys( $entry['scopes'] );

			$groups[] = array(
				'key'    => (string) ( $entry['group']['key'] ?? '' ),
				'title'  => (string) ( $entry['group']['title'] ?? '' ),
				'scopes' => $scopes,
				'fields' => $fields,
				// Where ACF shows the group, and the rule that keeps it out of
				// the portal on every product, if one does.
				'where'  => AcfLocationText::describe( $location ),
				'never'  => AcfLocationText::never_in_portal( $location, $scopes ),
			);
		}

		return self::mark_shared_names( $groups );
	}

	/**
	 * Say which fields share a name with another one.
	 *
	 * The portal knows a field by its name, and ACF stores it under that name
	 * too, so two fields with one name on the same kind of object are one value
	 * to the portal: it shows the first and leaves the other out. Approving
	 * both used to look like it would show both. Each is now told which others
	 * share its name, as "Group › Label".
	 *
	 * @param array<int, array<string, mixed>> $groups Discovered groups.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function mark_shared_names( array $groups ): array {
		$holders = array();

		foreach ( $groups as $g => $group ) {
			foreach ( $group['fields'] as $f => $field ) {
				if ( empty( $field['supported'] ) || '' === $field['name'] ) {
					continue;
				}

				foreach ( $group['scopes'] as $scope ) {
					$holders[ $scope . '|' . $field['name'] ][] = array( $g, $f, $group['title'] . ' › ' . $field['label'] );
				}
			}
		}

		foreach ( $holders as $sharing ) {
			if ( count( $sharing ) < 2 ) {
				continue;
			}

			foreach ( $sharing as $holder ) {
				$others = array();

				foreach ( $sharing as $other ) {
					if ( array( $other[0], $other[1] ) !== array( $holder[0], $holder[1] ) ) {
						$others[] = $other[2];
					}
				}

				$current = (array) ( $groups[ $holder[0] ]['fields'][ $holder[1] ]['sharesName'] ?? array() );

				$groups[ $holder[0] ]['fields'][ $holder[1] ]['sharesName'] = array_values( array_unique( array_merge( $current, $others ) ) );
			}
		}

		return $groups;
	}

	/**
	 * Whether the portal can follow a field's conditional logic.
	 *
	 * `followed` when every rule uses an operator the portal understands and
	 * depends on a field ACF knows; `always` when it does not, in which case
	 * the portal shows the field whatever the rules say; empty when the field
	 * has no rules.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field.
	 * @param array<string, bool>  $keys      Every ACF field key there is.
	 */
	private static function conditional_status( array $acf_field, array $keys ): string {
		$logic = $acf_field['conditional_logic'] ?? 0;

		if ( ! is_array( $logic ) || array() === $logic ) {
			return '';
		}

		foreach ( $logic as $rule_group ) {
			if ( ! is_array( $rule_group ) || array() === $rule_group ) {
				return 'always';
			}

			foreach ( $rule_group as $rule ) {
				$operator = is_array( $rule ) ? (string) ( $rule['operator'] ?? '' ) : '';
				$target   = is_array( $rule ) ? (string) ( $rule['field'] ?? '' ) : '';

				if ( ! FieldConditions::supports( $operator ) || ! isset( $keys[ $target ] ) ) {
					return 'always';
				}

				if ( '==pattern' === $operator && ! FieldConditions::is_valid_pattern( (string) ( $rule['value'] ?? '' ) ) ) {
					return 'always';
				}
			}
		}

		return 'followed';
	}

	/**
	 * Record a group once, remembering every scope it was found under.
	 *
	 * @param array<string, array<string, mixed>> $found Groups found so far, by key.
	 * @param mixed                               $group Raw ACF field group.
	 * @param string                              $scope Scope it was found under.
	 */
	private function collect_group( array &$found, $group, string $scope ): void {
		if ( ! is_array( $group ) ) {
			return;
		}

		$key = (string) ( $group['key'] ?? '' );

		if ( '' === $key ) {
			return;
		}

		if ( ! isset( $found[ $key ] ) ) {
			$found[ $key ] = array(
				'group'  => $group,
				'scopes' => array(),
			);
		}

		$found[ $key ]['scopes'][ $scope ] = true;
	}

	/**
	 * The scopes a group's location rules point at, if any.
	 *
	 * A group points at products when any one of its rule sets holds a rule
	 * that names them: the product or variation post type, a product category,
	 * tag or attribute term, one particular product, or a parameter an add-on
	 * registers for products. Rules that exclude ("is not equal to") point at
	 * nothing in particular and are ignored.
	 *
	 * @param array<int, mixed> $location ACF location rules: an OR of ANDs.
	 *
	 * @return array<int, string>
	 */
	public static function scopes_targeted( array $location ): array {
		$scopes = array();

		foreach ( $location as $rule_group ) {
			foreach ( (array) $rule_group as $rule ) {
				if ( ! is_array( $rule ) || '==' !== (string) ( $rule['operator'] ?? '==' ) ) {
					continue;
				}

				$param = (string) ( $rule['param'] ?? '' );
				$value = (string) ( $rule['value'] ?? '' );
				$scope = '';

				if ( 'post_type' === $param ) {
					$scope = 'product' === $value ? FieldDefinition::SCOPE_PRODUCT : ( 'product_variation' === $value ? FieldDefinition::SCOPE_VARIATION : '' );
				} elseif ( in_array( $param, array( 'post_taxonomy', 'post_category', 'post_term' ), true ) ) {
					$scope = 1 === preg_match( '/^(product_cat|product_tag|product_type|product_visibility|product_shipping_class|pa_[a-z0-9_\-]+):/', $value ) ? FieldDefinition::SCOPE_PRODUCT : '';
				} elseif ( 'post' === $param && 1 === preg_match( '/^[0-9]+$/D', $value ) && function_exists( 'get_post_type' ) ) {
					$type  = (string) get_post_type( (int) $value );
					$scope = 'product' === $type ? FieldDefinition::SCOPE_PRODUCT : ( 'product_variation' === $type ? FieldDefinition::SCOPE_VARIATION : '' );
				} elseif ( 0 === strpos( $param, 'product' ) || 0 === strpos( $param, 'woo' ) ) {
					$scope = FieldDefinition::SCOPE_PRODUCT;
				}

				if ( '' !== $scope ) {
					$scopes[ $scope ] = true;
				}
			}
		}

		return array_keys( $scopes );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int             $object_id Product or variation id.
	 * @param FieldDefinition $field     Field definition.
	 *
	 * @return mixed
	 */
	public function get_value( int $object_id, FieldDefinition $field ) {
		if ( ! $this->is_available() ) {
			return '';
		}

		/*
		 * The raw value, not the formatted one: formatting turns an image field
		 * into an array or a url depending on its return setting, and a select
		 * into its label. The editor needs the stored value so that saving it
		 * back unchanged is genuinely unchanged.
		 */
		$value = get_field( (string) $field->storage( 'key', $field->key() ), $object_id, false );

		if ( null === $value || false === $value ) {
			return in_array( $field->type(), array( 'gallery', 'checkbox_group', 'multiselect' ), true ) ? array() : '';
		}

		return $this->from_storage( $field, $value );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int             $object_id Product or variation id.
	 * @param FieldDefinition $field     Field definition.
	 * @param mixed           $value     Already-sanitised value.
	 *
	 * @return true|\WP_Error
	 */
	public function save_value( int $object_id, FieldDefinition $field, $value ) {
		if ( ! $this->is_available() ) {
			return new \WP_Error(
				'kzsm_provider_unavailable',
				__( 'That field cannot be saved right now. Please try again later.', 'kanzoo-store-manager' )
			);
		}

		$value = $this->to_storage( $field, $value );
		$saved = update_field( (string) $field->storage( 'key', $field->key() ), $value, $object_id );

		/*
		 * update_field() returns false both for a failure and for a value that
		 * was already what it is being set to, so a false is only treated as a
		 * failure when the stored value actually disagrees afterwards.
		 */
		if ( false === $saved ) {
			$stored = get_field( (string) $field->storage( 'key', $field->key() ), $object_id, false );

			/*
			 * Scalars are compared as strings and lists as encoded structures.
			 * ACF normalises a value on write, so a number saved from a text
			 * control comes back as an integer: comparing those identically
			 * would report a failure on every successful save of that kind.
			 */
			$same = is_array( $stored ) || is_array( $value )
				? wp_json_encode( $stored ) === wp_json_encode( $value )
				: (string) $stored === (string) $value;

			if ( ! $same ) {
				return new \WP_Error(
					'kzsm_field_not_saved',
					__( 'That field could not be saved.', 'kanzoo-store-manager' )
				);
			}
		}

		return true;
	}

	/**
	 * A stored value in the form the portal's controls use.
	 *
	 * ACF keeps a date picker's value as `Ymd` — 20240131 — whatever display
	 * format the field is set to, and themes sort and compare on exactly that.
	 * The portal's date control speaks `Y-m-d`, and a browser shows a date box
	 * holding anything else as empty. The conversion lives here, beside the
	 * storage it describes, so neither the editor nor the sanitiser has to know
	 * that ACF keeps dates differently from everything else.
	 *
	 * A value that is not `Ymd` is passed through untouched: a date an earlier
	 * version of the portal stored as `Y-m-d` is then still shown, and the next
	 * save puts it back into ACF's own form.
	 *
	 * @param FieldDefinition $field Field definition.
	 * @param mixed           $value Raw stored value.
	 *
	 * @return mixed
	 */
	private function from_storage( FieldDefinition $field, $value ) {
		/*
		 * A field that holds a list can find a single value stored: a radio or
		 * select changed to checkboxes in ACF keeps what it had, and an import
		 * may write one. ACF reads that as a list of one (acf_get_array), so
		 * its own editor shows the box ticked. Read any other way it shows
		 * nothing ticked, and the next save writes a list without it.
		 */
		if ( in_array( $field->type(), array( 'checkbox_group', 'multiselect', 'gallery' ), true ) && ! is_array( $value ) ) {
			return is_scalar( $value ) && '' !== (string) $value ? array( (string) $value ) : array();
		}

		if ( 'date_picker' === $field->storage( 'acfType' ) && is_scalar( $value ) && 1 === preg_match( '/^(\d{4})(\d{2})(\d{2})$/', (string) $value, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return $parts[1] . '-' . $parts[2] . '-' . $parts[3];
		}

		return $value;
	}

	/**
	 * A sanitised value in the form ACF stores it, the reverse of from_storage().
	 *
	 * @param FieldDefinition $field Field definition.
	 * @param mixed           $value Already-sanitised value.
	 *
	 * @return mixed
	 */
	private function to_storage( FieldDefinition $field, $value ) {
		if ( 'date_picker' === $field->storage( 'acfType' ) && is_string( $value ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
			return $parts[1] . $parts[2] . $parts[3];
		}

		return $value;
	}

	/**
	 * Turn one ACF field into a portal definition, or null if it cannot be.
	 *
	 * @param mixed  $acf_field   Raw ACF field array.
	 * @param string $group_key   Field group key.
	 * @param string $group_title Field group title.
	 * @param string $scope       Field scope.
	 * @param int    $order       Display order.
	 * @param array  $conditional Rules for when it is shown, from conditions().
	 */
	private function to_definition( $acf_field, string $group_key, string $group_title, string $scope, int $order, array $conditional = array() ): ?FieldDefinition {
		if ( ! is_array( $acf_field ) ) {
			return null;
		}

		$acf_type = (string) ( $acf_field['type'] ?? '' );

		// A type this provider cannot round-trip is not offered at all.
		if ( ! self::can_offer( $acf_field ) ) {
			return null;
		}

		/*
		 * `multiple` turns a select into a list without changing its type, and
		 * ACF then stores an array. Reading that setting is the difference
		 * between showing every choice the store made and overwriting all of
		 * them with one the first time somebody presses Save.
		 */
		$is_multiple = ! empty( $acf_field['multiple'] ) && isset( self::MULTIPLE_MAP[ $acf_type ] );
		$type        = $is_multiple ? self::MULTIPLE_MAP[ $acf_type ] : self::TYPE_MAP[ $acf_type ];

		$name = (string) ( $acf_field['name'] ?? '' );
		$key  = (string) ( $acf_field['key'] ?? '' );

		if ( '' === $name || '' === $key ) {
			return null;
		}

		return FieldDefinition::from_array(
			array(
				'key'         => $name,
				'provider'    => $this->id(),
				'label'       => (string) ( $acf_field['label'] ?? $name ),
				'type'        => $type,
				'section'     => 'acf_' . $group_key,
				'scope'       => $scope,
				'description' => (string) ( $acf_field['instructions'] ?? '' ),
				'placeholder' => (string) ( $acf_field['placeholder'] ?? '' ),
				'required'    => ! empty( $acf_field['required'] ),
				'readonly'    => ! empty( $acf_field['readonly'] ) || ! empty( $acf_field['disabled'] ),
				'default'     => $acf_field['default_value'] ?? '',
				'order'       => 100 + $order,
				'options'     => $this->choices( $acf_field, $acf_type ),
				'validation'  => $this->rules( $acf_field, $acf_type ),
				'conditional' => $conditional,
				// Written back through ACF by its own key, never by name.
				'storage'     => array(
					'key'     => $key,
					'group'   => $group_key,
					'title'   => $group_title,
					'acfType' => $acf_type,
				),
			)
		);
	}

	/**
	 * The choices a choice-type ACF field offers.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field array.
	 * @param string               $acf_type  ACF field type.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function choices( array $acf_field, string $acf_type ): array {
		if ( ! in_array( $acf_type, array( 'select', 'radio', 'button_group', 'checkbox' ), true ) ) {
			return array();
		}

		$choices = array();

		foreach ( (array) ( $acf_field['choices'] ?? array() ) as $value => $label ) {
			$choices[] = array(
				'value' => (string) $value,
				'label' => is_scalar( $label ) ? (string) $label : (string) $value,
			);
		}

		return $choices;
	}

	/**
	 * The validation rules ACF declares that the portal can enforce.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field array.
	 * @param string               $acf_type  ACF field type.
	 *
	 * @return array<string, mixed>
	 */
	private function rules( array $acf_field, string $acf_type ): array {
		$rules = array();

		/*
		 * For ACF a required true/false is one that must be switched on: its
		 * validate_value() refuses a required switch left off. Off is still an
		 * answer for any other switch, so the portal is told which this is.
		 */
		if ( 'true_false' === $acf_type && ! empty( $acf_field['required'] ) ) {
			$rules['mustBeOn'] = true;
		}

		if ( in_array( $acf_type, array( 'number', 'range' ), true ) ) {
			if ( isset( $acf_field['min'] ) && '' !== $acf_field['min'] ) {
				$rules['min'] = (float) $acf_field['min'];
			}

			if ( isset( $acf_field['max'] ) && '' !== $acf_field['max'] ) {
				$rules['max'] = (float) $acf_field['max'];
			}
		}

		if ( isset( $acf_field['maxlength'] ) && '' !== $acf_field['maxlength'] ) {
			$rules['maxLength'] = (int) $acf_field['maxlength'];
		}

		/*
		 * The types and largest size an ACF file field accepts. ACF keeps the
		 * types as a list of extensions, "pdf, docx", and the size in
		 * megabytes unless a unit is given.
		 */
		if ( 'file' === $acf_type ) {
			$types = preg_split( '/[\s,]+/', strtolower( (string) ( $acf_field['mime_types'] ?? '' ) ) );
			$types = array_values( array_filter( array_map( static fn ( string $type ) => ltrim( $type, '.' ), is_array( $types ) ? $types : array() ) ) );

			if ( array() !== $types ) {
				$rules['mimeTypes'] = $types;
			}

			$bytes = self::bytes( $acf_field['max_size'] ?? '' );

			if ( $bytes > 0 ) {
				$rules['maxSize'] = $bytes;
			}
		}

		// How many photos a gallery must and may hold, as ACF enforces it.
		if ( 'gallery' === $acf_type ) {
			if ( isset( $acf_field['min'] ) && (int) $acf_field['min'] > 0 ) {
				$rules['minItems'] = (int) $acf_field['min'];
			}

			if ( isset( $acf_field['max'] ) && (int) $acf_field['max'] > 0 ) {
				$rules['maxItems'] = (int) $acf_field['max'];
			}
		}

		/*
		 * ACF keeps a text area as it was typed, markup and all, and a theme
		 * printing it shows the markup. Stripping tags on the way back in
		 * would turn a link or a bold word into plain text the first time
		 * somebody corrected a typo, so these keep the markup a post may hold.
		 */
		if ( 'textarea' === $acf_type ) {
			$rules['html'] = true;
		}

		/*
		 * ACF's time and colour pickers store a fixed format, and the theme
		 * that reads them expects it: a time as hours, minutes and seconds, a
		 * colour as a hex code, or rgba() when the picker offers transparency.
		 * The portal shows them as text, so the format is checked here rather
		 * than letting "2pm" or "dark blue" through to a template that cannot
		 * read it.
		 */
		if ( 'time_picker' === $acf_type ) {
			$rules['format']  = 'time';
			$rules['pattern'] = '^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$';
			$rules['message'] = __( 'Please enter a time as hours and minutes, such as 14:30.', 'kanzoo-store-manager' );
		}

		if ( 'color_picker' === $acf_type ) {
			$rules['format']  = 'color';
			$rules['pattern'] = empty( $acf_field['enable_opacity'] )
				? '^#([0-9A-Fa-f]{3}){1,2}$'
				: '^(#([0-9A-Fa-f]{3}){1,2}|rgba?\\(\\s*[0-9]{1,3}\\s*,\\s*[0-9]{1,3}\\s*,\\s*[0-9]{1,3}\\s*(,\\s*(0|1|0?\\.[0-9]+)\\s*)?\\))$';
			$rules['message'] = empty( $acf_field['enable_opacity'] )
				? __( 'Please enter a colour as a code such as #336699.', 'kanzoo-store-manager' )
				: __( 'Please enter a colour as a code such as #336699, or as rgba(51, 102, 153, 0.5) to make it see-through.', 'kanzoo-store-manager' );
		}

		return $rules;
	}

	/**
	 * An ACF file size setting in bytes, or 0 when there is none.
	 *
	 * @param mixed $setting "2", "2 MB", "500 KB" or empty.
	 */
	private static function bytes( $setting ): int {
		if ( ! is_scalar( $setting ) || 1 !== preg_match( '/^\s*(\d+(?:\.\d+)?)\s*(b|kb|mb|gb)?\s*$/i', (string) $setting, $parts ) ) {
			return 0;
		}

		$units = array(
			'b'  => 1,
			'kb' => 1024,
			'mb' => 1048576,
			'gb' => 1073741824,
		);

		$unit = strtolower( $parts[2] ?? '' );

		return (int) round( (float) $parts[1] * $units[ '' === $unit ? 'mb' : $unit ] );
	}

	/**
	 * Name the portal's sections after the ACF groups they came from.
	 *
	 * Without this, every ACF field lands in a section the editor has no label
	 * for and the groups the administrator built disappear.
	 *
	 * Untyped for the same reason as the router's query variable filter: this is
	 * a public filter, and a third-party callback that returns the wrong shape
	 * should not be able to fatal the portal from here.
	 *
	 * Asked about the product being edited, not about products in general. ACF
	 * groups can be attached to one category, one product type, one template or
	 * one product, and a section resolved from a hypothetical new product misses
	 * every one of those — leaving its fields with a section that was never
	 * registered, which the editor cannot draw.
	 *
	 * @param mixed  $sections  Sections.
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Field scope.
	 *
	 * @return mixed
	 */
	public function register_sections( $sections, $object_id = 0, $scope = FieldDefinition::SCOPE_PRODUCT ) {
		if ( ! is_array( $sections ) || ! $this->is_available() ) {
			return $sections;
		}

		$seen = array();

		foreach ( $sections as $section ) {
			$seen[ $section['id'] ] = true;
		}

		$order = 100;

		foreach ( $this->get_fields( (int) $object_id, (string) $scope ) as $definition ) {
			$id = $definition->section();

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$sections[]  = array(
				'id'    => $id,
				'label' => (string) $definition->storage( 'title', __( 'More details', 'kanzoo-store-manager' ) ),
				'order' => $order,
			);

			++$order;
		}

		return $sections;
	}
}
