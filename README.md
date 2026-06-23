# Container

A minimal PHP service container with singleton, factory, decorator, and protect support.

Implements `ArrayAccess` for convenience, but the named API is preferred.

---

## Installation

```bash
composer require studiokaizen/dependency-injection
```

Requires PHP 8.4 or higher.

---

## Project structure

```
studiokaizen/dependency-injection
├── src/
│   ├── Exceptions/
│   │   ├── ContainerException.php
│   │   └── NotFoundException.php
│   ├── Container.php
│   ├── ContainerInterface.php
│   ├── ServiceProvider.php
│   └── ServiceProviderInterface.php
├── composer.json
└── README.md
```

The `Zen\DependencyInjection` namespace maps to `src/` via PSR-4.

---

## Exceptions

| Exception | Thrown when |
|---|---|
| `NotFoundException` | `get()` or `extend()` on an undefined key |
| `ContainerException` | Circular dependency, invalid extend target, protected service violation, non-string key |

`NotFoundException` extends `ContainerException`, so you can catch either selectively or together.

```php
use Zen\DependencyInjection\ContainerException;
use Zen\DependencyInjection\NotFoundException;

try {
    $container->get('missing');
} catch (NotFoundException $e) {
    // undefined key
} catch (ContainerException $e) {
    // everything else
}
```

---

## Registration methods

| Method | Closure invoked? | Cached? |
|---|---|---|
| `singleton()` | Once | Yes |
| `factory()` | Every resolution | No |
| `instance()` | Never (pre-built) | Yes |
| `protect()` | Never (stored as-is) | — |
| `set()` | Depends on value | Depends |

---

## Singletons

A singleton closure is invoked once. Every subsequent resolution returns the
same cached instance.

```php
use Zen\DependencyInjection\Container;
use Zen\DependencyInjection\ContainerInterface;

$container = new Container();

$container->singleton('db', function (ContainerInterface $c) {
    return new PDO($c->get('db.dsn'));
});

$container->set('db.dsn', 'mysql:host=localhost;dbname=app');

$db1 = $container->get('db');
$db2 = $container->get('db');

assert($db1 === $db2); // same instance
```

---

## Factories

A factory closure is invoked on every resolution — no caching.

```php
$container->factory('request', function (Container $c) {
    return new Request($_SERVER);
});

$r1 = $container->get('request');
$r2 = $container->get('request');

assert($r1 !== $r2); // different instances
```

---

## Pre-built instances

Use `instance()` to register an object that has already been constructed.
It is treated as an already-resolved singleton.

```php
$logger = new FileLogger('/var/log/app.log');

$container->instance('logger', $logger);

assert($container->get('logger') === $logger);
```

---

## Protected closures

Use `protect()` to store a closure as a plain value. The container will
never invoke it — it is returned as-is. Useful for storing callable
configuration or event handlers.

```php
$container->protect('hash', function (string $value): string {
    return password_hash($value, PASSWORD_BCRYPT);
});

$hash = $container->get('hash'); // returns the Closure itself

echo $hash('secret'); // invoke it yourself
```

Without `protect()`, the closure would be treated as a service definition
and invoked by the container during resolution.

---

## Decorators

`extend()` wraps an existing service definition. The original closure is
resolved first, and its result is passed to your decorator alongside the
container.

```php
$container->singleton('logger', function () {
    return new FileLogger('/var/log/app.log');
});

$container->extend('logger', function (FileLogger $logger, Container $c) {
    return new TimestampLogger($logger); // wraps the original
});

$logger = $container->get('logger'); // TimestampLogger instance
```

Factory services remain factories after being extended — the decorator
runs on every resolution.

```php
$container->factory('mailer', function () {
    return new Mailer();
});

$container->extend('mailer', function (Mailer $mailer, Container $c) {
    $mailer->setFrom($c->get('mail.from'));
    return $mailer;
});

// A fresh, decorated Mailer is produced on every resolve.
```

Multiple decorators can be stacked — they are applied in registration order.

```php
$container->singleton('cache', fn() => new ArrayCache());

$container->extend('cache', fn($cache) => new LoggingCache($cache));
$container->extend('cache', fn($cache) => new MetricsCache($cache));

// Resolution order: ArrayCache → LoggingCache → MetricsCache
```

---

## Removing a binding

```php
$container->forget('logger');

$container->has('logger'); // false
```

`forget()` clears all internal state for the key — the binding, any cached
singleton instance, and its factory or protected flags.

---

## Service Providers

Group related bindings into a provider by extending `ServiceProvider`.
`boot()` has an empty default so you only override what you need.

The container is passed through `register()` and `boot()` rather than the
constructor, so providers are plain objects with no dependencies until the
container activates them.

Providers are loaded in two phases — `register()` first across all providers,
then `boot()` — so every service is available by the time wiring happens.

```php
use Zen\DependencyInjection\ContainerInterface;
use Zen\DependencyInjection\ServiceProvider;

class DatabaseServiceProvider extends ServiceProvider
{
    public function register(ContainerInterface $container): void
    {
        $container->set('db.dsn', 'mysql:host=localhost;dbname=app');

        $container->singleton('db', function (ContainerInterface $c) {
            return new PDO($c->get('db.dsn'));
        });
    }
}

class LogServiceProvider extends ServiceProvider
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton('logger', function () {
            return new FileLogger('/var/log/app.log');
        });
    }

    public function boot(ContainerInterface $container): void
    {
        // Safe to resolve here — all providers have registered by now.
        $db = $container->get('db');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
}
```

Register all providers first, then call `boot()` once:

```php
$container = new Container();

$container->register(new DatabaseServiceProvider());
$container->register(new LogServiceProvider());

$container->boot(); // calls boot() on all providers in order
```

**Rules:**
- `register()` — bind only. Never call `get()` here; sibling providers may not have run yet.
- `boot()` — resolve freely. All bindings are in place by the time this runs.

---

## ArrayAccess

The container implements `ArrayAccess` as a shorthand for the most common
operations.

```php
// Registration — uses set() semantics
$container['db.dsn'] = 'mysql:host=localhost;dbname=app';

// Resolution
$dsn = $container['db.dsn'];

// Check
isset($container['db.dsn']); // true

// Removal
unset($container['db.dsn']);
```

> **Note:** Array syntax always uses `set()` semantics. To register a
> factory, singleton, or protected closure, use the named methods directly.
> A closure assigned via `$container['key'] = fn() => ...` will be treated
> as a singleton definition, not a factory or protected value.

---

## Circular dependency detection

The container tracks services currently being resolved. If a circular
dependency is encountered, a `ContainerException` is thrown immediately
rather than causing infinite recursion.

```php
$container->singleton('a', fn(Container $c) => $c->get('b'));
$container->singleton('b', fn(Container $c) => $c->get('a'));

$container->get('a'); // throws ContainerException: Circular dependency detected for "a"
```

---

## Error reference

| Situation | Exception |
|---|---|
| `get()` on an undefined key | `NotFoundException` |
| `extend()` on an undefined key | `NotFoundException` |
| Circular dependency detected | `ContainerException` |
| `extend()` on a non-closure binding | `ContainerException` |
| `extend()` on a protected closure | `ContainerException` |
| Non-string key via ArrayAccess | `ContainerException` |
