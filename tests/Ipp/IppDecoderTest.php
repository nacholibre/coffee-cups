<?php

declare(strict_types=1);

namespace CoffeeCups\Tests\Ipp;

use CoffeeCups\Exceptions\IppException;
use CoffeeCups\Ipp\IppAttributeGroup;
use CoffeeCups\Ipp\IppDecoder;
use CoffeeCups\Ipp\IppValueTag;
use PHPUnit\Framework\TestCase;

class IppDecoderTest extends TestCase
{
    public function testDecodeTooShortData(): void
    {
        $this->expectException(IppException::class);
        $this->expectExceptionMessage('too short');

        $decoder = new IppDecoder("\x02\x00");
        $decoder->decode();
    }

    public function testDecodeMinimalResponse(): void
    {
        // IPP 2.0, status 0x0000 (success), request-id 1, end-of-attributes
        $data = pack('CCnN', 2, 0, 0x0000, 1);
        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $this->assertSame(['major' => 2, 'minor' => 0], $result['version']);
        $this->assertSame(0, $result['statusCode']);
        $this->assertSame(1, $result['requestId']);
        $this->assertSame([], $result['attributes']);
    }

    public function testDecodeSingleOperationGroup(): void
    {
        $data = $this->buildHeader(0x0000, 1);

        // Operation attributes group
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttribute(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $this->assertCount(1, $result['attributes']);
        $this->assertArrayHasKey('operation', $result['attributes']);
        $this->assertCount(1, $result['attributes']['operation']);
        $this->assertSame('utf-8', $result['attributes']['operation'][0]['attributes-charset']);
    }

    public function testDecodeSingleJobGroup(): void
    {
        $data = $this->buildHeader(0x0000, 1);

        // Operation attributes (required)
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttribute(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');

        // Job attributes group
        $data .= pack('C', IppAttributeGroup::JOB_ATTRIBUTES->value);
        $data .= $this->buildIntegerAttribute(IppValueTag::INTEGER, 'job-id', 42);
        $data .= $this->buildStringAttribute(IppValueTag::URI, 'job-uri', 'ipp://localhost/jobs/42');

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $this->assertArrayHasKey('job', $result['attributes']);
        $this->assertCount(1, $result['attributes']['job']);
        $this->assertSame(42, $result['attributes']['job'][0]['job-id']);
        $this->assertSame('ipp://localhost/jobs/42', $result['attributes']['job'][0]['job-uri']);
    }

    public function testDecodeMultipleJobGroups(): void
    {
        $data = $this->buildHeader(0x0000, 1);

        // Operation attributes
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttribute(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');

        // First job
        $data .= pack('C', IppAttributeGroup::JOB_ATTRIBUTES->value);
        $data .= $this->buildIntegerAttribute(IppValueTag::INTEGER, 'job-id', 1);
        $data .= $this->buildStringAttribute(IppValueTag::NAME_WITHOUT_LANGUAGE, 'job-name', 'First Job');

        // Second job
        $data .= pack('C', IppAttributeGroup::JOB_ATTRIBUTES->value);
        $data .= $this->buildIntegerAttribute(IppValueTag::INTEGER, 'job-id', 2);
        $data .= $this->buildStringAttribute(IppValueTag::NAME_WITHOUT_LANGUAGE, 'job-name', 'Second Job');

        // Third job
        $data .= pack('C', IppAttributeGroup::JOB_ATTRIBUTES->value);
        $data .= $this->buildIntegerAttribute(IppValueTag::INTEGER, 'job-id', 3);
        $data .= $this->buildStringAttribute(IppValueTag::NAME_WITHOUT_LANGUAGE, 'job-name', 'Third Job');

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $this->assertArrayHasKey('job', $result['attributes']);
        $this->assertCount(3, $result['attributes']['job']);

        $this->assertSame(1, $result['attributes']['job'][0]['job-id']);
        $this->assertSame('First Job', $result['attributes']['job'][0]['job-name']);

        $this->assertSame(2, $result['attributes']['job'][1]['job-id']);
        $this->assertSame('Second Job', $result['attributes']['job'][1]['job-name']);

        $this->assertSame(3, $result['attributes']['job'][2]['job-id']);
        $this->assertSame('Third Job', $result['attributes']['job'][2]['job-name']);
    }

    public function testDecodeMultiplePrinterGroups(): void
    {
        $data = $this->buildHeader(0x0000, 1);

        // Operation attributes
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttribute(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');

        // First printer
        $data .= pack('C', IppAttributeGroup::PRINTER_ATTRIBUTES->value);
        $data .= $this->buildStringAttribute(IppValueTag::NAME_WITHOUT_LANGUAGE, 'printer-name', 'Printer_A');
        $data .= $this->buildStringAttribute(IppValueTag::URI, 'printer-uri-supported', 'ipp://localhost/printers/Printer_A');

        // Second printer
        $data .= pack('C', IppAttributeGroup::PRINTER_ATTRIBUTES->value);
        $data .= $this->buildStringAttribute(IppValueTag::NAME_WITHOUT_LANGUAGE, 'printer-name', 'Printer_B');
        $data .= $this->buildStringAttribute(IppValueTag::URI, 'printer-uri-supported', 'ipp://localhost/printers/Printer_B');

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $this->assertArrayHasKey('printer', $result['attributes']);
        $this->assertCount(2, $result['attributes']['printer']);

        $this->assertSame('Printer_A', $result['attributes']['printer'][0]['printer-name']);
        $this->assertSame('Printer_B', $result['attributes']['printer'][1]['printer-name']);
    }

    public function testDecodeMultiValuedAttribute(): void
    {
        $data = $this->buildHeader(0x0000, 1);

        $data .= pack('C', IppAttributeGroup::PRINTER_ATTRIBUTES->value);

        // First value with name
        $data .= pack('C', IppValueTag::KEYWORD->value);
        $data .= pack('n', strlen('media-supported'));
        $data .= 'media-supported';
        $data .= pack('n', strlen('iso_a4_210x297mm'));
        $data .= 'iso_a4_210x297mm';

        // Second value with empty name (additional value)
        $data .= pack('C', IppValueTag::KEYWORD->value);
        $data .= pack('n', 0); // empty name = additional value
        $data .= pack('n', strlen('na_letter_8.5x11in'));
        $data .= 'na_letter_8.5x11in';

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $mediaSupported = $result['attributes']['printer'][0]['media-supported'];
        $this->assertIsArray($mediaSupported);
        $this->assertCount(2, $mediaSupported);
        $this->assertSame('iso_a4_210x297mm', $mediaSupported[0]);
        $this->assertSame('na_letter_8.5x11in', $mediaSupported[1]);
    }

    public function testDecodeBooleanAttribute(): void
    {
        $data = $this->buildHeader(0x0000, 1);

        $data .= pack('C', IppAttributeGroup::PRINTER_ATTRIBUTES->value);
        $data .= $this->buildBooleanAttribute('printer-is-accepting-jobs', true);

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $decoder = new IppDecoder($data);
        $result = $decoder->decode();

        $this->assertTrue($result['attributes']['printer'][0]['printer-is-accepting-jobs']);
    }

    private function buildHeader(int $statusCode, int $requestId): string
    {
        return pack('CCnN', 2, 0, $statusCode, $requestId);
    }

    private function buildStringAttribute(IppValueTag $tag, string $name, string $value): string
    {
        $data = pack('C', $tag->value);
        $data .= pack('n', strlen($name));
        $data .= $name;
        $data .= pack('n', strlen($value));
        $data .= $value;

        return $data;
    }

    private function buildIntegerAttribute(IppValueTag $tag, string $name, int $value): string
    {
        $data = pack('C', $tag->value);
        $data .= pack('n', strlen($name));
        $data .= $name;
        $data .= pack('n', 4);
        $data .= pack('N', $value);

        return $data;
    }

    private function buildBooleanAttribute(string $name, bool $value): string
    {
        $data = pack('C', IppValueTag::BOOLEAN->value);
        $data .= pack('n', strlen($name));
        $data .= $name;
        $data .= pack('n', 1);
        $data .= pack('C', $value ? 1 : 0);

        return $data;
    }
}
