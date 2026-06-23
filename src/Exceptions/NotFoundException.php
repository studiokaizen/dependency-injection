<?php

namespace Zen\DependencyInjection\Exceptions;

use Zen\DependencyInjection\Exceptions\ContainerException;

/**
 * Thrown when a requested service key is not registered in the container.
 *
 * Extends ContainerException so callers can catch either this specific
 * exception or the broader ContainerException depending on how granular
 * their error handling needs to be.
 *
 * @package Zen\DependencyInjection
 *
 * @example
 *   try {
 *       $container->get('missing');
 *   } catch (NotFoundException $e) {
 *       // register a default or fail gracefully
 *   }
 */
class NotFoundException extends ContainerException {}
