<?php
/**
 * Every callback the plugin hands WordPress, checked for the fatal that
 * `strict_types` makes possible.
 *
 * WordPress passes hook arguments loosely: a filter that usually receives a
 * string can receive null, false or an object, and an action fired by another
 * plugin may pass nothing at all. Under `declare( strict_types = 1 )` a scalar
 * type declaration turns any of those into an uncatchable TypeError — a white
 * screen, not a warning.
 *
 * So rather than reading the source and hoping, this boots the plugin for real
 * and reflects over the callbacks that are actually registered.
 */

declare( strict_types = 1 );

$GLOBALS['is_admin'] = true;

require __DIR__ . '/boot.php';

$risky = array();
$total = 0;

foreach ( $GLOBALS['hooks'] as $hook => $byPriority ) {
	foreach ( $byPriority as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			try {
				if ( is_array( $callback ) ) {
					$reflection = new ReflectionMethod( $callback[0], $callback[1] );
					$name       = ( is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0] ) . '::' . $callback[1];
				} elseif ( $callback instanceof Closure ) {
					$reflection = new ReflectionFunction( $callback );
					$name       = 'closure in ' . str_replace( dirname( __DIR__, 2 ) . '/', '', (string) $reflection->getFileName() ) . ':' . $reflection->getStartLine();
				} else {
					$reflection = new ReflectionFunction( $callback );
					$name       = (string) $callback;
				}
			} catch ( ReflectionException $e ) {
				continue;
			}

			$total++;

			foreach ( $reflection->getParameters() as $parameter ) {
				$type = $parameter->getType();

				if ( ! $type instanceof ReflectionNamedType || $type->allowsNull() ) {
					continue;
				}

				if ( ! in_array( $type->getName(), array( 'string', 'int', 'float', 'bool', 'array' ), true ) ) {
					continue;
				}

				if ( $parameter->isOptional() ) {
					continue;
				}

				$risky[] = sprintf(
					'%-22s %s( %s $%s )',
					$hook,
					$name,
					$type->getName(),
					$parameter->getName()
				);
			}
		}
	}
}

printf( "%d registered callbacks reflected over\n", $total );

if ( array() === $risky ) {
	echo "None declares a required scalar parameter, so no hook argument can fatal on type.\n";
	exit( 0 );
}

echo "\nThese would fatal if WordPress passed null, false or nothing:\n";

foreach ( array_unique( $risky ) as $line ) {
	echo '  ' . $line . "\n";
}

exit( 1 );
