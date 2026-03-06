<?php

declare(strict_types=1);

namespace CoffeeCups\Tests\Ipp;

use CoffeeCups\Ipp\IppAttributeGroup;
use CoffeeCups\Ipp\IppResponse;
use CoffeeCups\Ipp\IppValueTag;
use PHPUnit\Framework\TestCase;

class IppResponseTest extends TestCase
{
    public function testGetJobAttributesReturnsSingleSet(): void
    {
        $data = $this->buildResponseWithJobs([
            ['job-id' => 1, 'job-name' => 'First'],
            ['job-id' => 2, 'job-name' => 'Second'],
        ]);

        $response = new IppResponse($data);

        // getJobAttributes() returns the first set only
        $attrs = $response->getJobAttributes();
        $this->assertSame(1, $attrs['job-id']);
        $this->assertSame('First', $attrs['job-name']);
    }

    public function testGetAllJobAttributesReturnsAllSets(): void
    {
        $data = $this->buildResponseWithJobs([
            ['job-id' => 1, 'job-name' => 'First'],
            ['job-id' => 2, 'job-name' => 'Second'],
            ['job-id' => 3, 'job-name' => 'Third'],
        ]);

        $response = new IppResponse($data);

        $allJobs = $response->getAllJobAttributes();
        $this->assertCount(3, $allJobs);
        $this->assertSame(1, $allJobs[0]['job-id']);
        $this->assertSame(2, $allJobs[1]['job-id']);
        $this->assertSame(3, $allJobs[2]['job-id']);
    }

    public function testGetAllJobAttributesReturnsEmptyWhenNoJobs(): void
    {
        $data = $this->buildHeader(0x0000, 1);
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttr(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');
        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $response = new IppResponse($data);

        $this->assertSame([], $response->getAllJobAttributes());
        $this->assertSame([], $response->getJobAttributes());
    }

    public function testGetAllPrinterAttributesReturnsAllSets(): void
    {
        $data = $this->buildHeader(0x0000, 1);
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttr(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');

        // Two printers
        $data .= pack('C', IppAttributeGroup::PRINTER_ATTRIBUTES->value);
        $data .= $this->buildStringAttr(IppValueTag::NAME_WITHOUT_LANGUAGE, 'printer-name', 'PrinterA');

        $data .= pack('C', IppAttributeGroup::PRINTER_ATTRIBUTES->value);
        $data .= $this->buildStringAttr(IppValueTag::NAME_WITHOUT_LANGUAGE, 'printer-name', 'PrinterB');

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $response = new IppResponse($data);

        $allPrinters = $response->getAllPrinterAttributes();
        $this->assertCount(2, $allPrinters);
        $this->assertSame('PrinterA', $allPrinters[0]['printer-name']);
        $this->assertSame('PrinterB', $allPrinters[1]['printer-name']);

        // getPrinterAttributes() returns the first one
        $this->assertSame('PrinterA', $response->getPrinterAttributes()['printer-name']);
    }

    public function testGetJobIdFromResponse(): void
    {
        $data = $this->buildResponseWithJobs([
            ['job-id' => 42, 'job-uri' => 'ipp://localhost/jobs/42'],
        ]);

        $response = new IppResponse($data);

        $this->assertSame(42, $response->getJobId());
        $this->assertSame('ipp://localhost/jobs/42', $response->getJobUri());
    }

    public function testIsSuccessful(): void
    {
        $data = $this->buildHeader(0x0000, 1);
        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $response = new IppResponse($data);
        $this->assertTrue($response->isSuccessful());

        // Client error
        $data2 = $this->buildHeader(0x0400, 1);
        $data2 .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $response2 = new IppResponse($data2);
        $this->assertFalse($response2->isSuccessful());
    }

    public function testGetStatusMessage(): void
    {
        $data = $this->buildHeader(0x0000, 1);
        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttr(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');
        $data .= $this->buildStringAttr(IppValueTag::TEXT_WITHOUT_LANGUAGE, 'status-message', 'successful-ok');
        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        $response = new IppResponse($data);

        $this->assertSame('successful-ok', $response->getStatusMessage());
    }

    /**
     * @param list<array<string, mixed>> $jobs
     */
    private function buildResponseWithJobs(array $jobs): string
    {
        $data = $this->buildHeader(0x0000, 1);

        $data .= pack('C', IppAttributeGroup::OPERATION_ATTRIBUTES->value);
        $data .= $this->buildStringAttr(IppValueTag::CHARSET, 'attributes-charset', 'utf-8');

        foreach ($jobs as $job) {
            $data .= pack('C', IppAttributeGroup::JOB_ATTRIBUTES->value);
            if (isset($job['job-id'])) {
                $data .= $this->buildIntAttr('job-id', $job['job-id']);
            }
            if (isset($job['job-name'])) {
                $data .= $this->buildStringAttr(IppValueTag::NAME_WITHOUT_LANGUAGE, 'job-name', $job['job-name']);
            }
            if (isset($job['job-uri'])) {
                $data .= $this->buildStringAttr(IppValueTag::URI, 'job-uri', $job['job-uri']);
            }
        }

        $data .= pack('C', IppAttributeGroup::END_OF_ATTRIBUTES->value);

        return $data;
    }

    private function buildHeader(int $statusCode, int $requestId): string
    {
        return pack('CC', 2, 0) . pack('n', $statusCode) . pack('N', $requestId);
    }

    private function buildStringAttr(IppValueTag $tag, string $name, string $value): string
    {
        $data = pack('C', $tag->value);
        $data .= pack('n', strlen($name));
        $data .= $name;
        $data .= pack('n', strlen($value));
        $data .= $value;

        return $data;
    }

    private function buildIntAttr(string $name, int $value): string
    {
        $data = pack('C', IppValueTag::INTEGER->value);
        $data .= pack('n', strlen($name));
        $data .= $name;
        $data .= pack('n', 4);
        $data .= pack('N', $value);

        return $data;
    }
}
