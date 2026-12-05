<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Jsonl;

/**
 * How a JSON Lines artifact is written. Unicode and slashes stay unescaped so a Vietnamese or CJK
 * report reads as itself, and a null column can either be written as null or left out entirely.
 */
final readonly class JsonlOptions
{
    public function __construct(
        public bool $unescapedUnicode = true,
        public bool $unescapedSlashes = true,
        public bool $skipNulls = false,
    ) {
    }

    public function flags(): int
    {
        $flags = JSON_THROW_ON_ERROR;

        if ($this->unescapedUnicode) {
            $flags |= JSON_UNESCAPED_UNICODE;
        }

        if ($this->unescapedSlashes) {
            $flags |= JSON_UNESCAPED_SLASHES;
        }

        return $flags;
    }
}
