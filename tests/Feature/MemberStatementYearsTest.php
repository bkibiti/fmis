<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * The statement year list starts at the member's joining year (the register's at the earliest
 * member's), and always covers at least the last two years, through next year.
 */
class MemberStatementYearsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 12:00:00');
    }

    /**
     * @return array<string, array{string, array<int, int>}>
     */
    public static function joiningDates(): array
    {
        return [
            'joined years ago' => ['2022-01-01 09:00:00', [2022, 2023, 2024, 2025, 2026, 2027]],
            'joined this year' => ['2026-01-01 09:00:00', [2024, 2025, 2026, 2027]],
            'joined just after local new year' => ['2021-12-31 22:00:00', [2022, 2023, 2024, 2025, 2026, 2027]],
        ];
    }

    /**
     * @param  array<int, int>  $expectedYears
     */
    #[DataProvider('joiningDates')]
    public function test_member_page_offers_years_from_the_joining_year(string $joinedAt, array $expectedYears): void
    {
        $member = $this->memberJoinedAt($joinedAt);
        $staff = User::factory()->create();
        $staff->givePermissionTo(Permission::firstOrCreate(['name' => 'View Members', 'guard_name' => 'web']));

        $response = $this->actingAs($staff)->get(route('members.show', $member));

        $response->assertOk();
        $response->assertViewHas('years', $expectedYears);
    }

    /**
     * @param  array<int, int>  $expectedYears
     */
    #[DataProvider('joiningDates')]
    public function test_my_statement_offers_years_from_the_joining_year(string $joinedAt, array $expectedYears): void
    {
        $member = $this->memberJoinedAt($joinedAt);
        $user = User::factory()->create();
        $user->assignRole('Member Login');
        $member->user_id = $user->id;
        $member->save();

        $response = $this->actingAs($user)->get(route('account.statement'));

        $response->assertOk();
        $response->assertViewHas('years', $expectedYears);
    }

    public function test_register_offers_years_from_the_earliest_joining_year(): void
    {
        $this->memberJoinedAt('2026-01-01 09:00:00');
        $this->memberJoinedAt('2022-01-01 09:00:00');

        $response = $this->actingAs($this->contributionsViewer())->get(route('contributions.register'));

        $response->assertOk();
        $response->assertViewHas('years', [2022, 2023, 2024, 2025, 2026, 2027]);
    }

    public function test_register_offers_the_last_two_years_when_there_are_no_members(): void
    {
        $response = $this->actingAs($this->contributionsViewer())->get(route('contributions.register'));

        $response->assertOk();
        $response->assertViewHas('years', [2024, 2025, 2026, 2027]);
    }

    private function contributionsViewer(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'View Contributions', 'guard_name' => 'web']));

        return $user;
    }

    private function memberJoinedAt(string $joinedAt): Member
    {
        return Member::factory()->create(['created_at' => $joinedAt]);
    }
}
