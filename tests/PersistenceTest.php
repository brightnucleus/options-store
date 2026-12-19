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
