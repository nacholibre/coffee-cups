<?php

declare(strict_types=1);

namespace CoffeeCups\Ipp;

use CoffeeCups\Exceptions\IppException;

/**
 * Decodes IPP binary response data.
 */
class IppDecoder
{
    private int $offset = 0;

    public function __construct(
        private readonly string $data,
    ) {
    }

    /**
     * @return array{version: array{major: int, minor: int}, statusCode: int, requestId: int, attributes: array<string, list<array<string, mixed>>>}
     * @throws IppException
     */
    public function decode(): array
    {
        if (strlen($this->data) < 8) {
            throw new IppException('Invalid IPP response: too short');
        }

        $version = $this->readVersion();
        $statusCode = $this->readShort();
        $requestId = $this->readInt();

        $attributes = $this->readAttributes();

        return [
            'version' => $version,
            'statusCode' => $statusCode,
            'requestId' => $requestId,
            'attributes' => $attributes,
        ];
    }

    /**
     * @return array{major: int, minor: int}
     */
    private function readVersion(): array
    {
        $major = $this->readByte();
        $minor = $this->readByte();

        return ['major' => $major, 'minor' => $minor];
    }

    /**
     * Each group type maps to a list of attribute sets. For example, a Get-Jobs
     * response contains multiple job-attributes groups, one per job.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function readAttributes(): array
    {
        $groups = [];
        $currentGroupName = null;
        $currentGroupIndex = -1;
        $currentName = '';

        while ($this->offset < strlen($this->data)) {
            $tag = $this->readByte();

            // Check for attribute group tags
            if ($tag <= 0x0F) {
                if ($tag === IppAttributeGroup::END_OF_ATTRIBUTES->value) {
                    break;
                }

                $currentGroupName = match ($tag) {
                    IppAttributeGroup::OPERATION_ATTRIBUTES->value => 'operation',
                    IppAttributeGroup::JOB_ATTRIBUTES->value => 'job',
                    IppAttributeGroup::PRINTER_ATTRIBUTES->value => 'printer',
                    IppAttributeGroup::UNSUPPORTED_ATTRIBUTES->value => 'unsupported',
                    default => 'unknown',
                };

                if (!isset($groups[$currentGroupName])) {
                    $groups[$currentGroupName] = [];
                }

                // Each occurrence of a group tag starts a new attribute set
                $groups[$currentGroupName][] = [];
                $currentGroupIndex = count($groups[$currentGroupName]) - 1;

                continue;
            }

            if ($currentGroupName === null) {
                throw new IppException('Attribute found before attribute group tag');
            }

            // Read attribute name
            $nameLength = $this->readShort();

            if ($nameLength > 0) {
                $currentName = $this->readString($nameLength);
            }

            // Read attribute value
            $valueLength = $this->readShort();
            $value = $this->readValue($tag, $valueLength);

            // Store the attribute in the current group's current set
            $currentSet = &$groups[$currentGroupName][$currentGroupIndex];
            if (!isset($currentSet[$currentName])) {
                $currentSet[$currentName] = $value;
            } else {
                // Multi-valued attribute
                if (!is_array($currentSet[$currentName]) ||
                    !array_is_list($currentSet[$currentName])) {
                    $currentSet[$currentName] = [$currentSet[$currentName]];
                }
                $currentSet[$currentName][] = $value;
            }
            unset($currentSet);
        }

        return $groups;
    }

    private function readValue(int $tag, int $length): mixed
    {
        return match ($tag) {
            IppValueTag::INTEGER->value,
            IppValueTag::ENUM->value => $this->readInt(),
            IppValueTag::BOOLEAN->value => $this->readByte() === 1,
            IppValueTag::RANGE_OF_INTEGER->value => $this->readRangeOfInteger(),
            IppValueTag::RESOLUTION->value => $this->readResolution(),
            IppValueTag::DATE_TIME->value => $this->readDateTime($length),
            default => $this->readString($length),
        };
    }

    private function readByte(): int
    {
        $byte = unpack('C', $this->data, $this->offset);
        $this->offset += 1;

        return $byte[1];
    }

    private function readShort(): int
    {
        $short = unpack('n', $this->data, $this->offset);
        $this->offset += 2;

        return $short[1];
    }

    private function readInt(): int
    {
        $int = unpack('N', $this->data, $this->offset);
        $this->offset += 4;

        // Handle signed integers
        $value = $int[1];
        if ($value >= 0x80000000) {
            $value -= 0x100000000;
        }

        return (int) $value;
    }

    private function readString(int $length): string
    {
        $string = substr($this->data, $this->offset, $length);
        $this->offset += $length;

        return $string;
    }

    /**
     * @return array{int, int}
     */
    private function readRangeOfInteger(): array
    {
        return [$this->readInt(), $this->readInt()];
    }

    /**
     * @return array{crossFeed: int, feed: int, units: int}
     */
    private function readResolution(): array
    {
        return [
            'crossFeed' => $this->readInt(),
            'feed' => $this->readInt(),
            'units' => $this->readByte(),
        ];
    }

    private function readDateTime(int $length): string
    {
        // IPP DateTime is 11 bytes
        $raw = $this->readString($length);
        if (strlen($raw) !== 11) {
            return $raw;
        }

        $unpacked = unpack('nyear/Cmonth/Cday/Chour/Cminute/Csecond/Cdeci/adir/Choffset/Cmoffset', $raw);
        if ($unpacked === false) {
            return $raw;
        }

        return sprintf(
            '%04d-%02d-%02dT%02d:%02d:%02d%s%02d:%02d',
            $unpacked['year'],
            $unpacked['month'],
            $unpacked['day'],
            $unpacked['hour'],
            $unpacked['minute'],
            $unpacked['second'],
            $unpacked['dir'],
            $unpacked['hoffset'],
            $unpacked['moffset'],
        );
    }
}
