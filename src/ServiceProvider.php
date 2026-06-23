<?php

namespace Zen\DependencyInjection;

/**
 * Convenience base class for service providers.
 *
 * Implements ServiceProviderInterface with an empty boot() default so
 * concrete providers only need to override what they use. The container
 * is passed through register() and boot() rather than the constructor,
 * keeping providers free of dependencies until the container activates them.
 *
 * Providers that cannot extend this class (e.g. they already extend another
 * base) may implement ServiceProviderInterface directly.
 *
 * @package Zen\DependencyInjection
 *
 * @example
 *   class DatabaseServiceProvider extends ServiceProvider
 *   {
 *       public function register(ContainerInterface $container): void
 *       {
 *           $container->singleton('db', function (ContainerInterface $c) {
 *               return new PDO($c->get('db.dsn'));
 *           });
 *       }
 *
 *       public function boot(ContainerInterface $container): void
 *       {
 *           $container->get('db')->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
 *       }
 *   }
 *
 *   $container->register(new DatabaseServiceProvider());
 *   $container->boot();
 */
abstract class ServiceProvider implements ServiceProviderInterface
{
    /**
     * Binds services into the container.
     *
     * @param ContainerInterface $container The application container.
     */
    abstract public function register(ContainerInterface $container): void;

    /**
     * Bootstraps services after all providers have been registered.
     *
     * Override this method to run logic that requires other services
     * to already be bound. The default implementation is a no-op.
     *
     * @param ContainerInterface $container The application container.
     */
    public function boot(ContainerInterface $container): void {}
}
