<?php

namespace BrightNucleus\OptionsStore\OptionRepository;

use BrightNucleus\OptionsStore\Exception\UnknownOptionKey;
use BrightNucleus\OptionsStore\Option;
use BrightNucleus\OptionsStore\OptionRepository;
use WeakMap;
use WeakReference;

/**
 * Track repository ownership without changing serialized options or requiring
 * new methods on a copy of IdentityMap loaded by another plugin.
 *
 * @internal
 */
final class OptionOwners
{
    /** @return WeakMap<Option, WeakReference<OptionRepository>|false> */
    private static function registrations(IdentityMap $map): WeakMap
    {
        static $maps;
        $maps ??= new WeakMap();
        return $maps[$map] ??= new WeakMap();
    }

    public static function register(IdentityMap $map, Option $option, OptionRepository $repository): Option
    {
        $owners = self::registrations($map);
        $owner = $owners[$option] ?? false;
        if ($owner && $owner->get() !== $repository) {
            $option = clone $option;
        }

        $option = $map->put($option, $repository);
        $owners[$option] = WeakReference::create($repository);
        return $option;
    }

    public static function repositoryFor(IdentityMap $map, Option $option): OptionRepository
    {
        $owner = self::registrations($map)[$option] ?? null;
        if ($owner === null) {
            // Standalone options and repositories from 0.1.x save by key.
            return $map->getRepository($option->getKey());
        }

        // Never redirect a purged or expired option to a replacement store.
        $repository = $owner ? $owner->get() : null;
        return $repository ?? throw UnknownOptionKey::fromKey($option->getKey());
    }

    public static function isRegistered(IdentityMap $map, Option $option, OptionRepository $repository): bool
    {
        $owner = self::registrations($map)[$option] ?? false;
        return $owner && $owner->get() === $repository && $map->has($option->getKey());
    }

    public static function purge(IdentityMap $map): void
    {
        // Keep a marker only while someone still holds the old option.
        $owners = self::registrations($map);
        foreach ($owners as $option => $owner) {
            $owners[$option] = false;
        }
    }
}
