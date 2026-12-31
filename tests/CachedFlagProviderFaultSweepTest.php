<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3FeatureFlagsDb\Tests;

use Rasuvaeff\PropertyTesting\Sim\Faults;
use Rasuvaeff\PropertyTesting\Sim\FaultSweep;
use Rasuvaeff\PropertyTesting\Sim\SimulationViolation;
use Rasuvaeff\Yii3FeatureFlags\Flag;
use Rasuvaeff\Yii3FeatureFlags\FlagConfig;
use Rasuvaeff\Yii3FeatureFlags\WritableFlagProvider;
use Rasuvaeff\Yii3FeatureFlagsDb\CachedFlagProvider;
use Rasuvaeff\Yii3FeatureFlagsDb\Tests\Support\FaultyCache;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;
use Yiisoft\Test\Support\SimpleCache\MemorySimpleCache;

/**
 * Fails every cache call in turn, before and after its effect.
 */
#[Test]
#[Covers(CachedFlagProvider::class)]
final class CachedFlagProviderFaultSweepTest
{
    public function aCacheFailureBreaksNeitherReadsNorWrites(): void
    {
        $report = (new FaultSweep(depth: 2))->run(static function (Faults $faults): void {
            $inner = self::store();
            $provider = new CachedFlagProvider(inner: $inner, cache: new FaultyCache(new MemorySimpleCache(), $faults));

            self::check(array_keys($provider->getFlags()) === ['old'], 'the first read is wrong');
            self::check(array_keys($provider->getFlags()) === ['old'], 'the cached read is wrong');

            $provider->save((new FlagConfig(enabled: true))->toFlag(name: 'new'));
            self::check(array_keys($inner->getFlags()) === ['old', 'new'], 'the write is lost');

            // an entry the cache failed to delete may be served until its TTL expires
            $stale = \in_array('cache.delete', $faults->fired(), strict: true);
            $names = array_keys($provider->getFlags());
            self::check($names === ['old', 'new'] || $stale, 'stale flags after a write');

            $provider->remove('old');
            self::check(array_keys($inner->getFlags()) === ['new'], 'the removal is lost');
        });

        Assert::same($report->operations, ['cache.get', 'cache.set', 'cache.delete']);
    }

    private static function store(): WritableFlagProvider
    {
        return new class (['old' => (new FlagConfig(enabled: true))->toFlag(name: 'old')]) implements WritableFlagProvider {
            /** @param array<string, Flag> $flags */
            public function __construct(private array $flags) {}

            #[\Override]
            public function getFlags(): array
            {
                return $this->flags;
            }

            #[\Override]
            public function save(Flag $flag): void
            {
                $this->flags[$flag->name] = $flag;
            }

            #[\Override]
            public function remove(string $name): void
            {
                unset($this->flags[$name]);
            }
        };
    }

    private static function check(bool $holds, string $violation): void
    {
        if (!$holds) {
            throw new SimulationViolation($violation);
        }
    }
}
