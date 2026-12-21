<?php

declare(strict_types=1);

namespace BrightNucleus\OptionsStore\Test;

use BrightNucleus\Config\ConfigFactory;
use BrightNucleus\OptionsStore\ConfigurableOptionsStore;
use BrightNucleus\OptionsStore\Exception\UnknownOptionKey;
use BrightNucleus\OptionsStore\Option\IntegerOption;
use BrightNucleus\OptionsStore\Option\StringOption;
use BrightNucleus\OptionsStore\OptionRepository\AggregateOptionRepository;
use BrightNucleus\OptionsStore\OptionRepository\IdentityMap;
use BrightNucleus\OptionsStore\OptionRepository\VolatileOptionRepository;
use BrightNucleus\OptionsStore\OptionsStore;
use BrightNucleus\OptionsStore\Test\TestClasses\RecordingRepository;
use BrightNucleus\OptionsStore\ValidationError\IntegerValidationError;
use BrightNucleus\Values\Exception\FailedToValidate;
use BrightNucleus\Values\Value;
use PHPUnit\Framework\TestCase;

final class PersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        IdentityMap::getInstance()->purge();
    }

    protected function tearDown(): void
    {
        IdentityMap::getInstance()->purge();
    }

    public function testConfiguredAggregateSavesSanitizedValuesAndReloadsThem(): void
    {
        $config = ConfigFactory::createFromArray([
            VolatileOptionRepository::class => [new StringOption('label', 'original')],
            RecordingRepository::class => [new IntegerOption('count', 1)],
        ]);
        $store = new ConfigurableOptionsStore($config);
        $store->set('label', '<b>New</b>');
        $count = $store->set('count', -42);

        self::assertTrue($store->persist());
        self::assertSame('New', $store->get('label')->getValue());
        $repository = IdentityMap::getInstance()->getRepository('count');
        self::assertInstanceOf(RecordingRepository::class, $repository);
        self::assertSame(['count' => '-42'], $repository->stored);
        self::assertSame($count, $store->get('count'));
        self::assertSame(-42, $count->getValue());
        self::assertCount(2, $store->getAll());
    }

    /** @dataProvider storedIntegers */
    public function testReadsIntegerStringsWrittenByOlderVersions(string $stored, int $expected): void
    {
        $repository = new RecordingRepository([new IntegerOption('count', 1, Value::CAN_BE_EMPTY)]);
        $repository->stored['count'] = $stored;

        self::assertSame($expected, $repository->find('count')->getValue());
        self::assertSame(0, $repository->attempts);
        self::assertTrue($repository->persist());
        self::assertSame($stored, $repository->stored['count']);
    }

    public static function storedIntegers(): array
    {
        return [
            ['42', 42], ['-7', -7], ['0', 0],
            [(string) PHP_INT_MIN, PHP_INT_MIN],
            [(string) PHP_INT_MAX, PHP_INT_MAX],
        ];
    }

    /** @dataProvider invalidIntegers */
    public function testMalformedStoredNumbersAreNotSilentlyTruncated(string $stored): void
    {
        $repository = new RecordingRepository([new IntegerOption('count', 1)]);
        $repository->stored['count'] = $stored;

        $this->expectException(FailedToValidate::class);
        $repository->find('count');
    }

    public static function invalidIntegers(): array
    {
        return [['12x'], ['12.5'], ['007'], [PHP_INT_MAX . '0']];
    }

    public function testRawNumericStringsStillFailIntegerValidation(): void
    {
        $store = new OptionsStore(new VolatileOptionRepository([new IntegerOption('count', 1)]));
        $this->expectException(FailedToValidate::class);
        $store->set('count', '42');
    }

    public function testFailedWriteIsReportedAndRetriedWithoutSkippingOtherRepositories(): void
    {
        $first = new RecordingRepository([new StringOption('one', 'original')]);
        $second = new RecordingRepository([new StringOption('two', 'other')]);
        $aggregate = new AggregateOptionRepository([$first, $second]);
        $first->writable = false;

        $option = $aggregate->find('one');
        self::assertInstanceOf(StringOption::class, $option);
        $option->setValue('pending', false);
        self::assertFalse($aggregate->save($option));
        self::assertSame([], $first->stored);
        self::assertTrue($aggregate->save($aggregate->find('two')));
        $second->attempts = 0;
        self::assertFalse($aggregate->persist());
        self::assertSame(1, $second->attempts);
        self::assertSame([], $first->stored);

        $first->writable = true;
        self::assertTrue($aggregate->persist());
        self::assertSame(['one' => 'pending'], $first->stored);
    }

    public function testRetainedOptionRetriesOnlyInItsOwnRepository(): void
    {
        $first = new RecordingRepository([new IntegerOption('count', 1)]);
        $option = $first->find('count');
        $second = new RecordingRepository([new IntegerOption('count', 2)]);
        $first->writable = false;

        self::assertSame($option, $option->setValue(-42));
        self::assertSame(0, $second->attempts);
        self::assertFalse($first->persist());
        self::assertSame(-42, $first->find('count')->getValue());
        self::assertSame(2, $second->find('count')->getValue());

        $first->writable = true;
        self::assertTrue($first->persist());
        self::assertSame(['count' => '-42'], $first->stored);
        self::assertSame([], $second->stored);
    }

    public function testAggregateUsesFirstMatchingSchemaEvenWhenAnotherRepositoryHasTheSameKey(): void
    {
        $first = new RecordingRepository([new IntegerOption('item', 1)]);
        $second = new RecordingRepository([new StringOption('item', 'other')]);
        $store = new OptionsStore(new AggregateOptionRepository([$first, $second]));

        self::assertSame($first->find('item'), $store->set('item', 23));
        self::assertSame(['item' => '23'], $first->stored);
        self::assertSame(0, $second->attempts);
        self::assertSame([$first->find('item'), $second->find('item')], $store->getAll()->getValues());
        self::assertSame(23, $store->get('item')->getValue());
        self::assertSame('other', $second->find('item')->getValue());
        self::assertSame($second, IdentityMap::getInstance()->getRepository('item'));
    }

    public function testReusingASchemaAndPurgingTheMapKeepRepositoriesIndependent(): void
    {
        $schema = [new IntegerOption('count', 1)];
        $first = new RecordingRepository($schema);
        $second = new RecordingRepository($schema);
        $first->stored['count'] = '5';
        $second->stored['count'] = '9';

        $retained = $first->find('count');
        self::assertNotSame($retained, $second->find('count'));
        self::assertSame(5, $retained->getValue());
        IdentityMap::getInstance()->purge();
        self::assertFalse(IdentityMap::getInstance()->has('count'));
        $second->find('count')->setValue(12);
        $restored = $first->find('count');
        self::assertNotSame($retained, $restored);
        self::assertSame($restored, $first->find('count'));
        self::assertSame(5, $restored->getValue());
        $restored->setValue(13);
        self::assertSame(['count' => '13'], $first->stored);
        self::assertSame(['count' => '12'], $second->stored);
    }

    /** @dataProvider invalidatedOwners */
    public function testExpiredOrPurgedOptionsCannotWriteToANewStore(bool $purge): void
    {
        $first = new RecordingRepository([new IntegerOption('count', 1)]);
        $option = $first->find('count');
        if ($purge) {
            IdentityMap::getInstance()->purge();
        }
        $second = new RecordingRepository([new IntegerOption('count', 2)]);
        unset($first);

        try {
            $option->setValue(3);
            self::fail('A detached option updated the replacement repository.');
        } catch (UnknownOptionKey $error) {
            self::assertSame(0, $second->attempts);
        }
    }

    public static function invalidatedOwners(): array
    {
        return ['expired' => [false], 'purged' => [true]];
    }

    public function testAnUnregisteredOptionRetainsTheOriginalKeyLookup(): void
    {
        $repository = new RecordingRepository([new IntegerOption('count', 1)]);
        $option = new IntegerOption('count', 2);
        $option->setValue(3);
        self::assertSame(['count' => '3'], $repository->stored);
    }

    public function testUnknownKeyCannotBeReadOrSaved(): void
    {
        $aggregate = new AggregateOptionRepository([new VolatileOptionRepository()]);
        self::assertFalse($aggregate->has('missing'));
        try {
            $aggregate->find('missing');
            self::fail('Expected a missing key.');
        } catch (UnknownOptionKey $error) {
            self::assertStringContainsString('missing', $error->getMessage());
        }

        $this->expectException(UnknownOptionKey::class);
        $aggregate->save(new StringOption('missing', 'new'));
    }

    public function testInvalidEmptyInputLeavesTheStoredValueAlone(): void
    {
        $repository = new RecordingRepository([new StringOption('label', 'unchanged')]);
        $store = new OptionsStore($repository);
        try {
            $store->set('label', '');
            self::fail('Expected an invalid value.');
        } catch (FailedToValidate $error) {
            self::assertStringContainsString(StringOption::class, $error->getMessage());
        }
        self::assertSame('unchanged', $store->get('label')->getValue());
        self::assertSame(0, $repository->attempts);
    }

    public function testDefaultAndCustomValidationMessages(): void
    {
        $option = new IntegerOption('count', 1);
        $error = new IntegerValidationError($option, null);
        self::assertSame($option, $error->getOption());
        self::assertStringContainsString('count', $error->getMessage());
        self::assertSame('Try again', (new IntegerValidationError($option, 'Try again'))->getMessage());
    }

    public function testAllowingEmptyStringsStillRejectsNull(): void
    {
        $option = new StringOption('label', '', Value::CAN_BE_EMPTY);
        $this->expectException(FailedToValidate::class);
        $option->setValue(null, false);
    }
}
