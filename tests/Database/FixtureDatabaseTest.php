<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two reference databases must be deterministic and must agree with the values a reviewer
 * approved. Everything a report will later be judged against is checked here first, so a wrong
 * report cannot hide behind a wrong fixture.
 */
final class FixtureDatabaseTest extends TestCase
{
    #[DataProvider('fixtures')]
    public function testARebuildLeavesTheSameSchemaAndTheSameTotals(string $fixture): void
    {
        FixtureDatabase::rebuild($fixture);
        $firstShape = FixtureDatabase::shape($fixture);
        $firstOracle = FixtureDatabase::oracle($fixture);

        FixtureDatabase::rebuild($fixture);

        self::assertSame($firstShape, FixtureDatabase::shape($fixture), $fixture . ' changed shape');
        self::assertSame($firstOracle, FixtureDatabase::oracle($fixture), $fixture . ' changed totals');
        self::assertNotSame([], $firstShape, $fixture . ' must have tables');
    }

    #[DataProvider('fixtures')]
    public function testTheOracleAgreesWithTheReviewedValues(string $fixture): void
    {
        FixtureDatabase::rebuild($fixture);

        self::assertSame(FixtureDatabase::expected($fixture), FixtureDatabase::oracle($fixture));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtures(): iterable
    {
        yield 'hospital' => ['hospital'];
    }

    public function testTheHospitalSeedForcesTheCasesAReportMustSurvive(): void
    {
        FixtureDatabase::rebuild('hospital');

        $count = static fn (string $sql): int => FixtureDatabase::count($sql);

        self::assertSame(2, $count('SELECT count(*) FROM hospital.department'), 'two departments');
        self::assertSame(
            1,
            $count("SELECT count(*) FROM hospital.appointment WHERE status = 'cancelled'"),
            'a cancelled appointment never becomes an encounter',
        );
        self::assertSame(
            1,
            $count(
                'SELECT count(*) FROM (SELECT encounter_id FROM hospital.encounter_service
                 GROUP BY encounter_id HAVING count(*) > 2) AS multi',
            ),
            'an encounter with more than two services',
        );
        self::assertSame(
            1,
            $count(
                'SELECT count(*) FROM (SELECT invoice_id FROM hospital.invoice_allocation
                 GROUP BY invoice_id HAVING count(DISTINCT payer_id) > 1) AS split',
            ),
            'an invoice split between two payers',
        );
        self::assertSame(
            1,
            $count("SELECT count(*) FROM hospital.payment WHERE kind = 'refund'"),
            'a refund',
        );
        self::assertSame(
            1,
            $count('SELECT count(*) FROM hospital.encounter WHERE discharged_at IS NULL'),
            'an encounter with a null optional field',
        );
        self::assertSame(
            1,
            $count(
                "SELECT count(*) FROM hospital.encounter
                 WHERE (started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date = DATE '2026-11-01'
                   AND (started_at AT TIME ZONE 'UTC')::date = DATE '2026-10-31'",
            ),
            'an encounter that falls on a different day in UTC than locally',
        );
    }
}
