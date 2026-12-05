<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use PDO;
use RuntimeException;

/**
 * The disposable PostgreSQL the reference reports are measured against. It is rebuilt from the
 * repository's own schema and seed, never from a dump, so the data and its reviewed totals cannot
 * drift apart.
 */
final class FixtureDatabase
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $dsn = getenv('REPORTER_FIXTURES_DSN');
        $dsn = is_string($dsn) && $dsn !== ''
            ? $dsn
            : 'pgsql:host=127.0.0.1;port=15437;dbname=reporter_fixtures';

        try {
            $connection = new PDO($dsn, 'reporter', 'reporter', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (\PDOException $failure) {
            throw new RuntimeException(
                'The fixtures database is not reachable. Start it with tools/fixtures-db reset.',
                0,
                $failure,
            );
        }

        self::$connection = $connection;

        return $connection;
    }

    /**
     * Rebuilds one fixture from its schema and seed, exactly as tools/fixtures-db does.
     */
    public static function rebuild(string $fixture): void
    {
        $connection = self::connection();

        foreach (['schema', 'seed'] as $step) {
            $connection->exec(self::read($fixture, $step));
        }
    }

    /**
     * Runs the fixture's oracle and returns its rows as "measure|grouping" keys with their values.
     *
     * @return array<string, string>
     */
    public static function oracle(string $fixture): array
    {
        $connection = self::connection();
        $connection->exec('SET search_path TO ' . $fixture);
        // PostgreSQL refuses several commands in one prepared statement, so the SET above is run on
        // its own and only the measuring query is sent here.
        $query = preg_replace('/^SET\s+search_path[^;]*;/mi', '', self::read($fixture, 'oracle'));
        $statement = $connection->query((string) $query);

        if ($statement === false) {
            throw new RuntimeException('The oracle query failed for ' . $fixture);
        }

        $measures = [];

        /** @var list<array{measure: string, grouping: string, value: string}> $rows */
        $rows = $statement->fetchAll();

        foreach ($rows as $row) {
            $measures[$row['measure'] . '|' . $row['grouping']] = $row['value'];
        }

        return $measures;
    }

    /**
     * The shape of a fixture: every table with its column names and types, so a rebuild can be
     * proved identical and not merely non-empty.
     *
     * @return array<string, string>
     */
    public static function shape(string $fixture): array
    {
        $statement = self::connection()->prepare(
            'SELECT table_name, column_name, data_type, is_nullable
             FROM information_schema.columns WHERE table_schema = :schema
             ORDER BY table_name, ordinal_position',
        );
        $statement->execute(['schema' => $fixture]);

        $shape = [];

        /** @var list<array{table_name: string, column_name: string, data_type: string, is_nullable: string}> $columns */
        $columns = $statement->fetchAll();

        foreach ($columns as $column) {
            $shape[$column['table_name'] . '.' . $column['column_name']]
                = $column['data_type'] . ' ' . $column['is_nullable'];
        }

        return $shape;
    }

    /**
     * Counts one scalar measurement, failing when the query cannot run.
     */
    public static function count(string $sql): int
    {
        $statement = self::connection()->query($sql);

        if ($statement === false) {
            throw new RuntimeException('The counting query failed: ' . $sql);
        }

        return (int) $statement->fetchColumn();
    }

    /**
     * The reviewed expected values of a fixture.
     *
     * @return array<string, string>
     */
    public static function expected(string $fixture): array
    {
        $manifest = json_decode(self::readFile($fixture, 'expected.json'), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($manifest)) {
            throw new RuntimeException('The expected-value manifest of ' . $fixture . ' is not a map.');
        }

        /** @var array<string, string> $manifest */
        return $manifest;
    }

    private static function read(string $fixture, string $step): string
    {
        return self::readFile($fixture, $step . '.sql');
    }

    private static function readFile(string $fixture, string $name): string
    {
        $path = dirname(__DIR__) . '/Fixtures/' . $fixture . '/' . $name;
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new RuntimeException('Missing fixture file: ' . $path);
        }

        return $contents;
    }
}
