<?php

use EntityORM\Collection;
use EntityORM\Tests\DB;
use EntityORM\Tests\Models\Pet;
use EntityORM\Tests\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CollectionTest extends TestCase
{
    private static ?DB $_ctx = null;

    /**
     * Fresh database for every test so mutating tests (add/remove/clear)
     * can't leak into the others.
     * Assumes `new DB()` creates and seeds a fresh database each time.
     */
    protected function setUp(): void
    {
        static::$_ctx = new DB();
    }

    /* ------------------------------------------------------------------ *
     * Data providers
     * ------------------------------------------------------------------ */

    /**
     * Every model you want the generic tests to run against.
     * To cover a new model, add ONE line: [ModelClass::class, 'dbPropertyName'].
     *
     * We pass the DB property name (not the Collection itself) because the
     * provider runs before setUp(), and we want the collection from the
     * fresh per-test DB.
     */
    public static function models(): array
    {
        return [
            'users' => [User::class, 'users'],
            'pets'  => [Pet::class, 'pets'],
        ];
    }

    /**
     * Models + a factory that builds a new, insertable instance.
     * Only add models whose constructor you can fill in here.
     */
    public static function creatableModels(): array
    {
        return [
            'users' => [
                User::class,
                'users',
                fn(int $n) => new User("new$n@gmail.com", "new$n"),
            ],
            // 'pets' => [Pet::class, 'pets', fn(int $n) => new Pet(/* ... */)],
        ];
    }

    private function collection(string $prop): Collection
    {
        return static::getDB()->$prop;
    }

    /* ------------------------------------------------------------------ *
     * Generic tests (run for every model in models())
     * ------------------------------------------------------------------ */

    #[Test]
    #[DataProvider('models')]
    public function select_all(string $class, string $prop)
    {
        $this->assertContainsOnlyInstancesOf($class, $this->collection($prop)->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function length_matches_items_count(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $this->assertCount($col->length, $col->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function seeded_table_is_not_empty(string $class, string $prop)
    {
        $this->assertGreaterThan(0, $this->collection($prop)->length);
    }

    #[Test]
    #[DataProvider('models')]
    public function first_returns_first_item(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $first = $col->first();

        $this->assertInstanceOf($class, $first);
        $this->assertEquals(array_values($col->items)[0], $first);
    }

    #[Test]
    #[DataProvider('models')]
    public function last_returns_last_item(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $items = array_values($col->items);

        $this->assertInstanceOf($class, $col->last());
        $this->assertEquals($items[count($items) - 1], $col->last());
    }

    /* ---- sql getter: plain collection ---- */

    #[Test]
    #[DataProvider('models')]
    public function plain_collection_has_sql_without_where_or_limit(string $class, string $prop)
    {
        $col = $this->collection($prop);

        $this->assertParsed($col);
        $this->assertStringNotContainsStringIgnoringCase('WHERE', $col->sql);
        $this->assertStringNotContainsStringIgnoringCase('LIMIT', $col->sql);
    }

    /* ---- take ---- */

    #[Test]
    #[DataProvider('models')]
    public function take_limits_number_of_items(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $taken = $col->take(1);

        $this->assertSqlContains('LIMIT', $taken);
        $this->assertCount(1, $taken->items);
        $this->assertContainsOnlyInstancesOf($class, $taken->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function take_larger_than_length_returns_everything(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $this->assertCount($col->length, $col->take($col->length + 100)->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function take_with_offset_skips_items(string $class, string $prop)
    {
        $col = $this->collection($prop);
        if ($col->length < 2)
            $this->markTestSkipped("Need at least 2 rows in $prop");

        $all = array_values($col->items);
        $taken = $col->take(1, 1);

        $this->assertSqlContains('LIMIT', $taken);
        $this->assertCount(1, $taken->items);
        $this->assertEquals($all[1], array_values($taken->items)[0]);
    }

    #[Test]
    #[DataProvider('models')]
    public function take_zero_returns_nothing(string $class, string $prop)
    {
        $this->assertCount(0, $this->collection($prop)->take(0)->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function take_does_not_mutate_original(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $before = $col->length;
        $sqlBefore = $col->sql;

        $col->take(1);

        $this->assertSame($sqlBefore, $col->sql);
        $this->assertEquals($before, $col->length);
        $this->assertCount($before, $col->items);
    }

    /* ---- where ---- */

    #[Test]
    #[DataProvider('models')]
    public function where_adds_where_clause(string $class, string $prop)
    {
        $result = $this->collection($prop)->where(fn($m) => $m->id == 1);

        $this->assertSqlContains('WHERE', $result);
    }

    #[Test]
    #[DataProvider('models')]
    public function where_does_not_mutate_original(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $before = $col->length;
        $sqlBefore = $col->sql;

        $col->where(fn($m) => $m->id == 1);

        $this->assertSame($sqlBefore, $col->sql);
        $this->assertEquals($before, $col->length);
    }

    #[Test]
    #[DataProvider('models')]
    public function where_by_id_returns_only_matching_row(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $id = $col->first()->id;

        $result = $col->where(fn($m) => $m->id == $id);

        $this->assertParsed($result);
        $this->assertEquals(1, $result->length);
        $this->assertEquals($id, $result->first()->id);
    }

    #[Test]
    #[DataProvider('models')]
    public function where_without_match_is_empty(string $class, string $prop)
    {
        $result = $this->collection($prop)->where(fn($m) => $m->id == -1);
        $this->assertParsed($result);
        $this->assertEquals(0, $result->length);
        $this->assertCount(0, $result->items);
        $this->assertNull($result->first());
    }

    #[Test]
    #[DataProvider('models')]
    public function where_with_captured_variable(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $id = $col->first()->id;

        $result = $col->where(fn($m) => $m->id == $id);

        // The captured $id must be resolved by the parser, not left to PHP
        $this->assertParsed($result);
        $this->assertEquals($id, $result->first()->id);
    }

    #[Test]
    #[DataProvider('models')]
    public function where_then_take(string $class, string $prop)
    {
        $result = $this->collection($prop)->where(fn($m) => $m->id > 0)->take(1);

        $this->assertSqlContains('WHERE', $result);
        $this->assertSqlContains('LIMIT', $result);
        $this->assertCount(1, $result->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function where_unparsable_is_not_translated_to_sql(string $class, string $prop)
    {
        $id = $this->collection($prop)->first()->id;

        $result = $this->collection($prop)
            ->where(fn($m) => $this->unparsableIdEquals($m, $id));

        $this->assertNotParsed($result);
    }

    #[Test]
    #[DataProvider('models')]
    public function where_parsed_and_unparsed_return_same_rows(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $id = $col->first()->id;

        $parsed = $col->where(fn($m) => $m->id == $id);
        $unparsed = $col->where(fn($m) => $this->unparsableIdEquals($m, $id));

        $this->assertParsed($parsed);
        $this->assertNotParsed($unparsed);
        $this->assertEquals(
            array_values($parsed->items),
            array_values($unparsed->items)
        );
    }

    /* ---- select / clear / remove ---- */

    #[Test]
    #[DataProvider('models')]
    public function select_returns_one_value_per_row(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $ids = $col->select(fn($m) => $m->id);

        $this->assertCount($col->length, $ids);
        $this->assertContainsOnlyNumeric($ids);
    }

    #[Test]
    #[DataProvider('models')]
    public function clear_empties_the_collection(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $col->clear();

        $this->assertEquals(0, $col->length);
        $this->assertCount(0, $col->items);
        $this->assertNull($col->first());
    }

        /* ------------------------------------------------------------------ *
     * clear(): generic tests
     * ------------------------------------------------------------------ */

    #[Test]
    #[DataProvider('models')]
    public function clear_is_persisted_in_database(string $class, string $prop)
    {
        $this->collection($prop)->clear();

        // Read through a brand new Collection instance, not the one we cleared
        $fresh = $this->collection($prop);
        $this->assertEquals(0, $fresh->length);
        $this->assertCount(0, $fresh->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function clear_twice_does_not_throw(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $col->clear();
        $col->clear();

        $this->assertEquals(0, $col->length);
    }

    #[Test]
    #[DataProvider('models')]
    public function clear_does_not_mutate_original_query(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $sqlBefore = $col->sql;

        $col->clear();

        $this->assertSame($sqlBefore, $col->sql);
        $this->assertStringNotContainsStringIgnoringCase('DELETE', $col->sql);
    }

    /* ---- clear on a filtered collection (parsed WHERE) ---- */

    #[Test]
    #[DataProvider('models')]
    public function clear_with_where_deletes_only_matching_rows(string $class, string $prop)
    {
        $col = $this->collection($prop);
        if ($col->length < 2)
            $this->markTestSkipped("Need at least 2 rows in $prop");

        $before = $col->length;
        $id = $col->first()->id;

        $filtered = $col->where(fn($m) => $m->id == $id);
        $this->assertParsed($filtered);
        $filtered->clear();

        $fresh = $this->collection($prop);
        $this->assertEquals($before - 1, $fresh->length);
        $this->assertCount(0, $fresh->where(fn($m) => $m->id == $id)->items);
    }

    #[Test]
    #[DataProvider('models')]
    public function clear_with_where_without_match_deletes_nothing(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $before = $col->length;

        $result = $col->where(fn($m) => $m->id == -1);
        $this->assertParsed($result);
        $result->clear();

        $this->assertEquals($before, $this->collection($prop)->length);
    }

    #[Test]
    #[DataProvider('models')]
    public function clear_with_chained_where_deletes_only_matching_rows(string $class, string $prop)
    {
        $col = $this->collection($prop);
        if ($col->length < 2)
            $this->markTestSkipped("Need at least 2 rows in $prop");

        $before = $col->length;
        $id = $col->first()->id;

        $col->where(fn($m) => $m->id > 0)
            ->where(fn($m) => $m->id == $id)
            ->clear();

        $this->assertEquals($before - 1, $this->collection($prop)->length);
    }

    /* ---- clear on an in-memory collection (unparsable WHERE) ---- */

    #[Test]
    #[DataProvider('models')]
    public function clear_on_unparsable_where_deletes_only_matching_rows(string $class, string $prop)
    {
        $col = $this->collection($prop);
        if ($col->length < 2)
            $this->markTestSkipped("Need at least 2 rows in $prop");

        $before = $col->length;
        $id = $col->first()->id;

        $filtered = $col->where(fn($m) => $this->unparsableIdEquals($m, $id));
        $this->assertNotParsed($filtered);
        $filtered->clear();

        $fresh = $this->collection($prop);
        $this->assertEquals($before - 1, $fresh->length);
        $this->assertCount(0, $fresh->where(fn($m) => $m->id == $id)->items);
    }

    /**
     * clear() ends up calling remove() with zero items here.
     * That must be a no-op, NOT "delete everything" or invalid SQL.
     */
    #[Test]
    #[DataProvider('models')]
    public function clear_on_unparsable_where_without_match_deletes_nothing(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $before = $col->length;

        $result = $col->where(fn($m) => $this->unparsableIdEquals($m, -1));
        $this->assertNotParsed($result);
        $result->clear();

        $this->assertEquals($before, $this->collection($prop)->length);
    }

    /* ---- clear on a take() collection ---- */

    /**
     * Likely to fail if DeleteQuery ignores LIMIT/OFFSET: the table
     * would be wiped instead of just the first row.
     */
    #[Test]
    #[DataProvider('models')]
    public function clear_on_taken_collection_deletes_only_taken_rows(string $class, string $prop)
    {
        $col = $this->collection($prop);
        if ($col->length < 2)
            $this->markTestSkipped("Need at least 2 rows in $prop");

        $before = $col->length;

        $col->take(1)->clear();

        $this->assertEquals($before - 1, $this->collection($prop)->length);
    }

    /* ------------------------------------------------------------------ *
     * clear(): generic tests that need to build new instances
     * ------------------------------------------------------------------ */

    #[Test]
    #[DataProvider('creatableModels')]
    public function clear_then_add_works(string $class, string $prop, callable $factory)
    {
        $col = $this->collection($prop);
        $col->clear();

        $col->add($factory(1));

        $this->assertEquals(1, $col->length);
        $this->assertInstanceOf($class, $col->first());
    }

    #[Test]
    #[DataProvider('creatableModels')]
    public function clear_removes_newly_added_items(string $class, string $prop, callable $factory)
    {
        $col = $this->collection($prop);
        $col->add($factory(1), $factory(2));

        $col->clear();

        $this->assertEquals(0, $this->collection($prop)->length);
    }

    /* ------------------------------------------------------------------ *
     * clear(): User-specific tests (depend on seeded data)
     * ------------------------------------------------------------------ */

    #[Test]
    public function clear_with_where_keeps_other_users()
    {
        $db = static::getDB();

        $db->users->where(fn($u) => $u->id == 1)->clear();

        $this->assertNull($db->users->where(fn($u) => $u->id == 1)->first());
        $this->assertNotNull($db->users->where(fn($u) => $u->id == 2)->first());
    }

    #[Test]
    public function clear_with_or_where_deletes_both_matches()
    {
        $db = static::getDB();
        $before = $db->users->length;

        $db->users->where(fn($u) => $u->id == 1 || $u->id == 2)->clear();

        $this->assertEquals($before - 2, $db->users->length);
    }

    #[Test]
    public function clear_on_unparsable_where_keeps_other_users()
    {
        $db = static::getDB();

        // unparsablePredicate() only matches id == 2
        $db->users->where(fn($u) => $this->unparsablePredicate($u))->clear();

        $this->assertNull($db->users->where(fn($u) => $u->id == 2)->first());
        $this->assertNotNull($db->users->where(fn($u) => $u->id == 1)->first());
    }

    #[Test]
    public function clear_pets_does_not_touch_users()
    {
        $db = static::getDB();
        $usersBefore = $db->users->length;

        $db->pets->clear();

        $this->assertEquals(0, $db->pets->length);
        $this->assertEquals($usersBefore, $db->users->length);
    }

    #[Test]
    #[DataProvider('models')]
    public function remove_deletes_only_given_item(string $class, string $prop)
    {
        $col = $this->collection($prop);
        $before = $col->length;
        $last = $col->last();

        $col->remove($last);

        $this->assertEquals($before - 1, $col->length);
        $this->assertCount(0, $col->where(fn($m) => $m->id == $last->id)->items);
    }

    /* ------------------------------------------------------------------ *
     * Generic add tests (only models that have a factory)
     * ------------------------------------------------------------------ */

    #[Test]
    #[DataProvider('creatableModels')]
    public function add_increases_length(string $class, string $prop, callable $factory)
    {
        $col = $this->collection($prop);
        $before = $col->length;

        $col->add($factory(1));

        $this->assertEquals($before + 1, $col->length);
    }

    #[Test]
    #[DataProvider('creatableModels')]
    public function add_multiple_items(string $class, string $prop, callable $factory)
    {
        $col = $this->collection($prop);
        $before = $col->length;

        $col->add($factory(1), $factory(2), $factory(3));

        $this->assertEquals($before + 3, $col->length);
    }

    #[Test]
    #[DataProvider('creatableModels')]
    public function add_then_find_by_last_insert_id(string $class, string $prop, callable $factory)
    {
        $db = static::getDB();
        $db->$prop->add($factory(1));
        $id = $db->lastInsertId;

        $found = $db->$prop->where(fn($m) => $m->id == $id)->first();

        $this->assertInstanceOf($class, $found);
    }

    #[Test]
    #[DataProvider('creatableModels')]
    public function remove_multiple_items(string $class, string $prop, callable $factory)
    {
        $col = $this->collection($prop);
        $col->add($factory(1), $factory(2));
        $before = $col->length;

        $col->remove($col->last(), $col->take(1)->first());

        $this->assertEquals($before - 2, $col->length);
    }

    /* ------------------------------------------------------------------ *
     * User-specific tests (depend on the seeded data / columns)
     * ------------------------------------------------------------------ */

    #[Test]
    public function select_column()
    {
        $email = static::getDB()->users
            ->where(fn($u) => $u->id == 1)
            ->select(fn($u) => $u->email)[0];
        $this->assertEquals("alice@example.com", $email);
    }

    #[Test]
    public function select_column_unparsable()
    {
        $email = static::getDB()->users
            ->where(fn($u) => $u->id == 1)
            ->select(fn($u) => $this->unparsableSelector($u))[0];
        $this->assertEquals("alice@example.com", $email);
    }

    #[Test]
    public function select_without_where()
    {
        $emails = static::getDB()->users->select(fn($u) => $u->email);

        $this->assertContains("alice@example.com", $emails);
    }

    #[Test]
    public function where()
    {
        $users = static::getDB()->users->where(fn($u) => $u->id == 2);

        $this->assertParsed($users);
        $this->assertEquals(2, $users->first()->id);
    }

    #[Test]
    public function where_multiple()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $u->id == 1 || $u->id == 2);

        $this->assertSqlContains(' OR ', $users);
        $this->assertEquals(2, $users->length);

        foreach ($users->items as $user)
            $this->assertContains($user->id, [1, 2]);
    }

    #[Test]
    public function where_and()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $u->id >= 1 && $u->id <= 2);

        $this->assertSqlContains(' AND ', $users);
        $this->assertEquals(2, $users->length);
    }

    #[Test]
    public function where_not_equal()
    {
        $users = static::getDB()->users->where(fn($u) => $u->id != 1);

        $this->assertParsed($users);
        foreach ($users->items as $user)
            $this->assertNotEquals(1, $user->id);
    }

    #[Test]
    public function where_string_column()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $u->email == "alice@example.com");

        $this->assertParsed($users);
        $this->assertNotNull($users->first());
        $this->assertEquals(1, $users->first()->id);
    }

    #[Test]
    public function where_chained_narrows_results()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $u->id == 1 || $u->id == 2)
            ->where(fn($u) => $u->id == 2);

        $this->assertParsed($users);
        $this->assertEquals(1, $users->length);
        $this->assertEquals(2, $users->first()->id);
    }

    #[Test]
    public function where_unparsable()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $this->unparsablePredicate($u));

        $this->assertNotParsed($users);
        $this->assertEquals(2, $users->first()->id);
    }

    #[Test]
    public function where_unparsable_items_all_match_predicate()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $this->unparsablePredicate($u));

        $this->assertCount(1, $users->items);
    }

    /**
     * Likely to fail until Collection::length takes the in-memory
     * fallback into account (it currently runs COUNT(*) on the query,
     * which has no WHERE when the predicate couldn't be parsed).
     */
    #[Test]
    public function where_unparsable_length_matches_items()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $this->unparsablePredicate($u));

        $this->assertEquals(1, $users->length);
    }

    #[Test]
    public function where_parsable_then_unparsable()
    {
        $users = static::getDB()->users
            ->where(fn($u) => $u->id == 1 || $u->id == 2)
            ->where(fn($u) => $this->unparsablePredicate($u));

        $this->assertNotParsed($users);
        $this->assertEquals(2, $users->first()->id);
    }

    #[Test]
    public function add()
    {
        $user = new User("new@gmail.com", "new");
        $db = static::getDB();
        $db->users->add($user);
        $userId = $db->lastInsertId;
        $user = $db->users
            ->where(fn($u) => $u->id === $userId)->first();
        $this->assertNotNull($user);
        $this->assertEquals("new@gmail.com", $user->email);
    }

    #[Test]
    public function remove()
    {
        $db = static::getDB();
        $user = $db->users->last();
        $db->users->remove($user);
        $found = $db->users
            ->where(fn($u) => $u->id == $user->id)->first();
        $this->assertNull($found);
    }

    #[Test]
    public function remove_keeps_other_users()
    {
        $db = static::getDB();
        $before = $db->users->length;

        $db->users->remove($db->users->last());

        $this->assertEquals($before - 1, $db->users->length);
        $this->assertNotNull($db->users->where(fn($u) => $u->id == 1)->first());
    }

    #[Test]
    public function clear()
    {
        $db = static::getDB();
        $db->users->clear();
        $this->assertEquals(0, $db->users->length);
    }

    /**
     * Likely to fail until Collection::last() handles an empty result
     * (take(1, length - 1) becomes take(1, -1)).
     */
    #[Test]
    public function last_on_empty_collection_returns_null()
    {
        $users = static::getDB()->users->where(fn($u) => $u->id == -1);

        $this->assertNull($users->last());
    }

    /* ------------------------------------------------------------------ *
     * Helpers (NOT tests)
     * ------------------------------------------------------------------ */

    /** Passes when the collection's query was fully translated to SQL. */
    private function assertParsed(Collection $col): void
    {
        $this->assertNotNull($col->sql, "Expected the query to be parsed into SQL");
    }

    /** Passes when the collection had to fall back to in-memory filtering. */
    private function assertNotParsed(Collection $col): void
    {
        $this->assertNull($col->sql, "Expected the query NOT to be parsed into SQL");
    }

    private function assertSqlContains(string $needle, Collection $col): void
    {
        $this->assertParsed($col);
        $this->assertStringContainsStringIgnoringCase($needle, $col->sql);
    }

    private function unparsableSelector(User $user)
    {
        return $user->email;
    }

    private function unparsablePredicate(User $user)
    {
        return $user->id == 2;
    }

    private function unparsableIdEquals(object $model, int $id): bool
    {
        return $model->id == $id;
    }

    private static function getDB(): DB
    {
        if (static::$_ctx === null)
            static::$_ctx = new DB();
        return static::$_ctx;
    }
}