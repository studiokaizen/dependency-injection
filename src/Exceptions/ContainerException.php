<?php

namespace Zen\DependencyInjection\Exceptions;

use RuntimeException;

/**
 * Thrown when a container operation fails.
 *
 * Covers the following conditions:
 *  - Circular dependency detected during resolution.
 *  - extend() called on a non-closure or protected binding.
 *  - A non-string key is used via ArrayAccess.
 *
 * {@see NotFoundException} is a subclass thrown specifically when a
 * requested key is not registered in the container.
 *
 * @package Zen\DependencyInjection
 *
 * @example
 *   try {
 *       $container->get('db');
 *   } catch (NotFoundException $e) {
 *       // key not registered
 *   } catch (ContainerException $e) {
 *       // resolution failed for another reason
 *   }
 */
class ContainerException extends RuntimeException {}
