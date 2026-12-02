<?php

namespace Tests\Feature\Database;

use App\Models\BallotRecord;
use App\Models\Member;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterParticipation;
use App\Models\VotingSession;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\Concerns\InspectsSchema;
use Tests\TestCase;

/**
 * SRS §11.2 / §18 secret-ballot separation at the schema and model level
 * (R-11.2-02, R-11.2-03, R-18-03). Phase 17 adds the behavioural tests.
 */
class BallotSchemaTest extends TestCase
{
    use InspectsSchema, RefreshDatabase;

    private const IDENTITY_TABLES = ['users', 'members', 'voting_sessions', 'voter_eligibility', 'voter_participations', 'voter_list_versions'];

    public function test_ballot_records_has_exactly_the_five_allowed_columns(): void
    {
        $this->assertSame(
            ['id', 'election_id', 'election_position_id', 'ballot_option_id', 'integrity_hash'],
            array_keys($this->columns('ballot_records')),
        );
    }

    public function test_ballot_records_has_no_identity_or_timing_columns(): void
    {
        $forbidden = '/user|member|session|eligib|particip|voter|ip_?addr|agent|device|reference|token|_at$|time|date|created|updated/i';

        foreach (array_keys($this->columns('ballot_records')) as $column) {
            $this->assertDoesNotMatchRegularExpression($forbidden, $column, "Forbidden ballot column [{$column}]");
        }
    }

    public function test_ballot_id_is_a_char36_primary_key_without_auto_increment(): void
    {
        $id = $this->columns('ballot_records')['id'];

        $this->assertSame('char(36)', $id->column_type);
        $this->assertStringNotContainsString('auto_increment', strtolower((string) $id->extra));
        $this->assertContains(['id'], $this->uniqueIndexes('ballot_records'));

        foreach ($this->columns('ballot_records') as $name => $column) {
            $this->assertStringNotContainsString('auto_increment', strtolower((string) $column->extra), $name);
        }
    }

    public function test_ballot_records_foreign_keys_point_only_at_ballot_side_tables(): void
    {
        $referenced = array_map(fn (array $fk) => $fk['referenced_table'], $this->foreignKeys('ballot_records'));

        sort($referenced);
        $this->assertSame(['ballot_options', 'election_positions'], $referenced);

        foreach ($referenced as $table) {
            $this->assertNotContains($table, self::IDENTITY_TABLES);
        }
    }

    public function test_nothing_references_ballot_records(): void
    {
        $this->assertSame([], $this->tablesReferencing('ballot_records'));
    }

    public function test_voter_side_tables_have_no_column_pointing_at_ballots(): void
    {
        foreach (self::IDENTITY_TABLES as $table) {
            foreach (array_keys($this->columns($table)) as $column) {
                $this->assertDoesNotMatchRegularExpression('/ballot/i', $column, "{$table}.{$column} links to the ballot side");
            }
            foreach ($this->foreignKeys($table) as $fk) {
                $this->assertStringNotContainsString('ballot', $fk['referenced_table'], "{$table} references {$fk['referenced_table']}");
            }
        }
    }

    public function test_ballot_option_composite_keys_enforce_post_and_election_consistency(): void
    {
        $keys = array_map(
            fn (array $fk) => [$fk['columns'], $fk['referenced_table'], $fk['referenced_columns']],
            $this->foreignKeys('ballot_records'),
        );

        $this->assertContains([['election_id', 'election_position_id'], 'election_positions', ['election_id', 'id']], $keys);
        $this->assertContains([['election_position_id', 'ballot_option_id'], 'ballot_options', ['election_position_id', 'id']], $keys);
    }

    public function test_ballot_model_is_unversioned_random_keyed_and_has_no_timestamps(): void
    {
        $ballot = new BallotRecord;

        $this->assertFalse($ballot->getIncrementing());
        $this->assertSame('string', $ballot->getKeyType());
        $this->assertFalse($ballot->usesTimestamps());

        $traits = class_uses_recursive(BallotRecord::class);
        $this->assertNotContains(HasUuids::class, $traits);
        $this->assertNotContains(HasVersion4Uuids::class, $traits);
        $this->assertSame([], $ballot->getFillable(), 'BallotRecord must never be mass assignable');
    }

    public function test_ballot_model_has_no_relationship_to_identity_models(): void
    {
        $forbidden = [User::class, Member::class, VotingSession::class, VoterEligibility::class, VoterParticipation::class];
        $relations = [];

        foreach ((new ReflectionClass(BallotRecord::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();
            if ($method->getDeclaringClass()->getName() !== BallotRecord::class
                || ! $type instanceof ReflectionNamedType
                || ! is_subclass_of($type->getName(), Relation::class)) {
                continue;
            }

            $relation = (new BallotRecord)->{$method->getName()}();
            $relations[$method->getName()] = get_class($relation->getRelated());
        }

        $this->assertNotEmpty($relations);
        foreach ($relations as $name => $related) {
            $this->assertNotContains($related, $forbidden, "BallotRecord::{$name}() links to identity model {$related}");
        }

        // Source-level guard: no identity class is even mentioned in the model.
        $source = (string) file_get_contents((new ReflectionClass(BallotRecord::class))->getFileName());
        foreach (['User::', 'Member::', 'VotingSession::', 'VoterEligibility::', 'VoterParticipation::', 'member_id', 'user_id'] as $needle) {
            $this->assertStringNotContainsString($needle, $source);
        }
    }

    public function test_voter_side_models_have_no_relationship_to_ballots(): void
    {
        foreach ([VoterParticipation::class, VoterEligibility::class, VotingSession::class, Member::class, User::class] as $model) {
            // 1. No relationship method resolves to a ballot record.
            foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $method->getReturnType();
                if ($method->getDeclaringClass()->getName() !== $model
                    || ! $type instanceof ReflectionNamedType
                    || ! is_subclass_of($type->getName(), Relation::class)) {
                    continue;
                }

                $related = get_class((new $model)->{$method->getName()}()->getRelated());
                $this->assertNotSame(BallotRecord::class, $related, "{$model}::{$method->getName()}() links to ballots");
            }

            // 2. No code reference at all (comments may mention it; code may not).
            $source = (string) file_get_contents((new ReflectionClass($model))->getFileName());
            $this->assertStringNotContainsString('BallotRecord::', $source, "{$model} must not reference BallotRecord");
            $this->assertStringNotContainsString('ballot_records', $source, "{$model} must not reference ballot_records");
        }
    }

    public function test_ballot_records_cannot_be_the_target_of_a_polymorphic_relation(): void
    {
        $this->assertNotContains(BallotRecord::class, MorphMap::MAP);
    }
}
