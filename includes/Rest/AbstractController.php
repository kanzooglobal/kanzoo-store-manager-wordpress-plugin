<?php
/**
 * Shared REST controller behaviour.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Rest;

use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Settings;
use Kanzoo\StoreManager\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Base class giving every endpoint the same authorization and response shape.
 *
 * Every private endpoint in this plugin goes through `authorize()`, which
 * checks, in order: the portal is switched on, the request is authenticated,
 * the user may open the portal, and the user holds the capability for this
 * specific action on this specific object.
 */
abstract class AbstractController implements ControllerInterface {

	/**
	 * Largest page size any list endpoint will serve.
	 *
	 * Enforced server-side regardless of what the client asks for, so a crafted
	 * request cannot ask the site to build a 10,000-row response.
	 */
	protected const MAX_PER_PAGE = 100;

	/**
	 * The route namespace.
	 */
	protected function namespace(): string {
		return RestServer::NAMESPACE_V1;
	}

	/**
	 * Build a permission callback for an action with no object.
	 *
	 * This deliberately performs no object-level check, because there is no
	 * object to check. A route carrying an id in its path must use
	 * `permission_for_object()` instead: used here, that route would be
	 * reduced to a plural capability check and stop defending against a
	 * request for someone else's product.
	 *
	 * @param string $action Authorization action, e.g. `products.read`.
	 *
	 * @return callable
	 */
	protected function permission_for( string $action ): callable {
		return function () use ( $action ) {
			return $this->authorize( $action );
		};
	}

	/**
	 * Build a permission callback for an action against the object in the route.
	 *
	 * @param string $action Authorization action, e.g. `products.edit`.
	 * @param string $param  Route parameter carrying the object id.
	 *
	 * @return callable
	 */
	protected function permission_for_object( string $action, string $param = 'id' ): callable {
		return function ( \WP_REST_Request $request ) use ( $action, $param ) {
			$id = (int) $request->get_param( $param );

			if ( $id <= 0 ) {
				return $this->error(
					'kzsm_invalid_object',
					__( 'That link is not valid.', 'kanzoo-store-manager' ),
					400
				);
			}

			return $this->authorize( $action, $id );
		};
	}

	/**
	 * Authorize an action, returning a REST-shaped error on failure.
	 *
	 * @param string   $action    Authorization action.
	 * @param int|null $object_id Object the action targets.
	 *
	 * @return true|\WP_Error
	 */
	protected function authorize( string $action, ?int $object_id = null ) {
		if ( ! Settings::get( 'enabled', true ) ) {
			return new \WP_Error(
				'kzsm_portal_disabled',
				__( 'The Store Manager is currently switched off.', 'kanzoo-store-manager' ),
				array( 'status' => 403 )
			);
		}

		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'kzsm_not_authenticated',
				__( 'Please sign in to continue.', 'kanzoo-store-manager' ),
				array( 'status' => 401 )
			);
		}

		if ( ! Permissions::can( $action, $object_id ) ) {
			return new \WP_Error(
				'kzsm_forbidden',
				__( 'You do not have permission to do that.', 'kanzoo-store-manager' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * A successful response in the plugin's envelope.
	 *
	 * @param mixed                $data   Payload.
	 * @param array<string, mixed> $meta   Metadata such as pagination.
	 * @param int                  $status HTTP status.
	 */
	protected function respond( $data, array $meta = array(), int $status = 200 ): \WP_REST_Response {
		$body = array( 'data' => $data );

		if ( array() !== $meta ) {
			$body['meta'] = $meta;
		}

		return new \WP_REST_Response( $body, $status );
	}

	/**
	 * A client-safe error.
	 *
	 * @param string               $code    Machine-readable code.
	 * @param string               $message Human-friendly message, already translated.
	 * @param int                  $status  HTTP status.
	 * @param array<string, mixed> $data    Extra client-safe data, e.g. field errors.
	 */
	protected function error( string $code, string $message, int $status = 400, array $data = array() ): \WP_Error {
		return new \WP_Error( $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}

	/**
	 * Translate an unexpected exception into a safe response.
	 *
	 * The technical detail goes to the log; the client is told something went
	 * wrong and nothing else. Stack traces, SQL and filesystem paths never
	 * reach the browser.
	 *
	 * @param \Throwable           $exception Caught exception.
	 * @param string               $context   Short description of what failed.
	 * @param array<string, mixed> $meta      Non-sensitive identifiers for the log.
	 */
	protected function unexpected( \Throwable $exception, string $context, array $meta = array() ): \WP_Error {
		Logger::error(
			$context . ': ' . $exception->getMessage(),
			array_merge( $meta, array( 'exception' => get_class( $exception ) ) )
		);

		return $this->error(
			'kzsm_unexpected_error',
			__( 'Something went wrong on our side. Please try again.', 'kanzoo-store-manager' ),
			500
		);
	}

	/**
	 * The answer when a change was made but could not be shown.
	 *
	 * The response to a save is built after the save. If building it throws —
	 * a plugin's filter inside a presenter, say — the change has already been
	 * made, and "something went wrong, please try again" would be untrue. For
	 * an order note that emails the customer it would also be harmful: trying
	 * again sends the email twice. So the person is told the change was saved
	 * and asked to reload to see it.
	 *
	 * @param \Throwable           $exception Caught exception.
	 * @param string               $context   Short description of what failed.
	 * @param array<string, mixed> $meta      Non-sensitive identifiers for the log.
	 */
	protected function saved_but_not_shown( \Throwable $exception, string $context, array $meta = array() ): \WP_Error {
		Logger::error(
			$context . ': ' . $exception->getMessage(),
			array_merge( $meta, array( 'exception' => get_class( $exception ) ) )
		);

		return $this->error(
			'kzsm_saved_not_shown',
			__( 'Your change was saved, but this page could not show it. Reload the page to see it, rather than making the change again.', 'kanzoo-store-manager' ),
			500
		);
	}

	/**
	 * Clamp a requested page size to something the server is willing to build.
	 *
	 * @param mixed $value Requested page size.
	 */
	protected function per_page( $value ): int {
		$per_page = (int) $value;

		if ( $per_page < 1 ) {
			$per_page = 20;
		}

		return min( $per_page, static::MAX_PER_PAGE );
	}

	/**
	 * Standard pagination metadata.
	 *
	 * @param int $page     Current page, 1-indexed.
	 * @param int $per_page Page size.
	 * @param int $total    Total matching records.
	 *
	 * @return array<string, int>
	 */
	protected function pagination( int $page, int $per_page, int $total ): array {
		return array(
			'page'       => max( 1, $page ),
			'perPage'    => $per_page,
			'total'      => max( 0, $total ),
			'totalPages' => $per_page > 0 ? (int) ceil( max( 0, $total ) / $per_page ) : 0,
		);
	}
}
