<?php
/**
 * Custom fields as they go out with a product or variation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

use Kanzoo\StoreManager\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * The custom-field part of a product or variation response.
 *
 * Every save ends by reading the object back to show what was stored, custom
 * fields included, and reading them runs other plugins' code: a field plugin,
 * the field filter. If that throws there, the save has already happened. A
 * fatal error in place of the answer would say it failed, and a person who
 * tries a new product again makes a second one. So a failure to read the
 * custom fields leaves them out of the answer, which says so, and everything
 * else is sent as normal.
 *
 * Leaving them out is safe as well as honest: the editor sends only fields it
 * was given and the person changed, so a screen without them cannot write
 * over any.
 */
final class FieldResponse {

	/**
	 * The custom-field keys for a detail response.
	 *
	 * @param FieldValues $fields    Field values service.
	 * @param int         $object_id Product or variation id, or 0 for a new one.
	 * @param string      $scope     FieldDefinition::SCOPE_*.
	 *
	 * @return array<string, mixed> customFields, customFieldSections,
	 *                              customFieldValues and customFieldMedia, plus
	 *                              customFieldsUnavailable when they could not
	 *                              be read.
	 */
	public static function for_object( FieldValues $fields, int $object_id, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
		try {
			$payload = $fields->payload( $object_id, $scope );

			return array(
				'customFields'        => $payload['fields'],
				'customFieldSections' => $payload['sections'],
				'customFieldValues'   => $payload['values'],
				'customFieldMedia'    => $fields->media_for( $payload['values'], $payload['fields'] ),
			);
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Reading custom fields for a response failed',
				array(
					'object_id' => $object_id,
					'scope'     => $scope,
					'exception' => get_class( $exception ),
				)
			);

			return array(
				'customFields'            => array(),
				'customFieldSections'     => array(),
				'customFieldValues'       => array(),
				'customFieldMedia'        => array(),
				'customFieldsUnavailable' => true,
			);
		}
	}
}
