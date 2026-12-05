<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

/**
 * The format ids the package ships. They are plain strings on purpose: an application registers its
 * own exporter under its own id without this list changing.
 */
final class Format
{
    public const CSV = 'csv';
    public const JSONL = 'jsonl';
    public const XLSX = 'xlsx';
    public const ODS = 'ods';
    public const PDF = 'pdf';
}
