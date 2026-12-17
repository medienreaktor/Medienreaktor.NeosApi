<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Endpoint\Nodes\Utility;

use Neos\Api\Endpoint\Nodes\Exception\InvalidPropertyValueException;
use Neos\Api\Endpoint\Nodes\Utility\NodePropertyValueConverter;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Media\Domain\Repository\AssetRepository;
use PHPUnit\Framework\Attributes\Test;

class NodePropertyValueConverterTest extends FunctionalTestCase
{
    #[Test]
    public function writesDatesAsRfc3339(): void
    {
        $values = NodePropertyValueConverter::toWrite(self::nodeType(), [
            'date' => '2026-02-28T09:30:00+01:00',
            'other' => '2026-02-28T09:30:00.123+01:00',
        ], $this->objectManager->get(AssetRepository::class))->values;

        self::assertEquals(new \DateTimeImmutable('2026-02-28T09:30:00+01:00'), $values['date']);
        self::assertEquals(new \DateTimeImmutable('2026-02-28T09:30:00.123+01:00'), $values['other']);
    }

    #[Test]
    public function rejectsImpossibleDates(): void
    {
        foreach (['2026-02-31T09:30:00+01:00', '2026-02-28T25:30:00+01:00', '2026-13-01T09:30:00.000+01:00', '28.02.2026'] as $date) {
            try {
                NodePropertyValueConverter::toWrite(self::nodeType(), ['date' => $date], $this->objectManager->get(AssetRepository::class));
                self::fail($date . ' was written');
            } catch (InvalidPropertyValueException $exception) {
                self::assertSame('The value of the property date is no RFC 3339 date', $exception->getMessage(), $date);
            }
        }
    }

    #[Test]
    public function handsOnWhatJsonCarries(): void
    {
        $values = NodePropertyValueConverter::toWrite(self::nodeType(), [
            'title' => 5,
            'rating' => 4,
            'date' => 5,
            'unknown' => ['id' => 'not-an-asset'],
        ], $this->objectManager->get(AssetRepository::class))->values;

        // the content repository rejects what doesn't fit, only integers become floats
        self::assertSame(['title' => 5, 'rating' => 4.0, 'date' => 5, 'unknown' => ['id' => 'not-an-asset']], $values);
    }

    private static function nodeType(): NodeType
    {
        return new NodeType(NodeTypeName::fromString('Neos.Api.Test:Dated'), [], ['properties' => ['date' => ['type' => 'DateTime'], 'other' => ['type' => 'DateTimeImmutable'], 'title' => ['type' => 'string'], 'rating' => ['type' => 'float']]]);
    }
}
