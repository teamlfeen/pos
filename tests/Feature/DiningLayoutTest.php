<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DiningFloor;
use App\Models\DiningSection;
use App\Models\DiningTable;
use App\Models\Plan;
use App\Models\User;
use App\Services\DiningLayout;
use App\Services\MenuOrdering;
use App\Support\Navigation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** طاولات المطعم (TAS-3616): للفرع الذي فيه صالة فقط، وطوابق وأقسام بأنواع وسعات، والإنشاء الجماعي، والترحيل */
class DiningLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function signup(string $email, string $site = 'store'): User
    {
        $this->signupStore([
            'store_name' => 'مطعم الطوابق', 'owner_name' => 'سالم', 'email' => $email, 'phone' => '05011'.substr((string) crc32($email), -5),
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'restaurant', 'site_type' => $site,
        ])->assertRedirect();
        auth()->logout();

        return User::where('email', $email)->firstOrFail();
    }

    private function restaurant(): void
    {
        $this->owner = $this->signup('floors@food.test');
        $this->branch = Branch::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
    }

    private function navHasTables(User $user): bool
    {
        return collect(Navigation::groups($user->fresh(), true))->flatten()->containsStrict('restaurant.tables.index');
    }

    private function posTables(): TestResponse
    {
        $register = CashRegister::where('branch_id', $this->branch->id)->firstOrFail();

        return $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $register->id]))->assertOk();
    }

    public function test_cloud_kitchen_gets_no_tables_and_no_tables_screens(): void
    {
        $owner = $this->signup('cloud@food.test', 'cloud');
        $branch = Branch::where('establishment_id', $owner->establishment_id)->firstOrFail();
        $this->assertTrue($branch->isCloud());
        $this->assertSame(0, DiningTable::where('establishment_id', $owner->establishment_id)->count());
        $this->assertSame(0, DiningFloor::where('establishment_id', $owner->establishment_id)->count());

        // لا رابط في القائمة، والصفحة تشرح أن الطاولات للفرع الذي فيه صالة، ولا يُضاف طابق لفرع سحابي
        $this->assertFalse($this->navHasTables($owner));
        $this->actingAs($owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('لا يوجد فرع فيه صالة.');
        $this->actingAs($owner)->post(route('restaurant.tables.floors.store'), ['branch_id' => $branch->id, 'name' => 'الأرضي'])->assertNotFound();
        $this->assertSame([], DiningLayout::branches($owner->establishment_id)->pluck('id')->all());
    }

    public function test_branch_turned_cloud_hides_its_tables_in_pos_and_menu(): void
    {
        $this->restaurant();
        $this->assertCount(10, $this->posTables()->json('tables'));
        $this->assertTrue($this->navHasTables($this->owner));

        MenuOrdering::save($this->branch, ['dine_in' => ['on' => 1]]);
        $this->branch->save();
        $this->assertCount(10, MenuOrdering::forMenu($this->branch->fresh())['tables']);

        $this->branch->update(['site_type' => 'cloud']);
        $this->assertSame([], $this->posTables()->json('tables'));
        $this->assertSame([], MenuOrdering::forMenu($this->branch->fresh())['tables']);
        $this->assertFalse($this->navHasTables($this->owner));
    }

    public function test_floors_sections_kinds_and_capacity(): void
    {
        $this->restaurant();
        // التجهيز: الطابق الأرضي وقسم «الصالة» المختلط و10 طاولات
        $ground = DiningFloor::where('branch_id', $this->branch->id)->sole();
        $hall = DiningSection::where('dining_floor_id', $ground->id)->sole();
        $this->assertSame(['الطابق الأرضي', 'الصالة', 'mixed', 10], [$ground->name, $hall->name, $hall->kind, $hall->tables()->count()]);

        $this->actingAs($this->owner)->post(route('restaurant.tables.floors.store'), ['branch_id' => $this->branch->id, 'name' => 'الطابق الأول', 'name_en' => 'First floor'])->assertSessionHasNoErrors();
        $first = DiningFloor::where(['branch_id' => $this->branch->id, 'name' => 'الطابق الأول'])->sole();
        $this->actingAs($this->owner)->post(route('restaurant.tables.sections.store'), ['dining_floor_id' => $first->id, 'name' => 'قسم العائلات', 'name_en' => 'Families', 'kind' => 'families'])->assertSessionHasNoErrors();
        $families = DiningSection::where(['branch_id' => $this->branch->id, 'name' => 'قسم العائلات'])->sole();
        $this->assertSame([$first->id, 'families'], [$families->dining_floor_id, $families->kind]);
        $this->actingAs($this->owner)->post(route('restaurant.tables.sections.store'), ['dining_floor_id' => $first->id, 'name' => 'x', 'kind' => 'vip'])->assertSessionHasErrors('kind');

        // طاولة بسعة من 2 إلى 6، ونوعها الخاص يغلب نوع القسم؛ وأقل عدد أكبر من الأكثر خطأ، والاسم المكرر في الفرع خطأ
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $families->id, 'name' => 'F1', 'min_seats' => 2, 'seats' => 6, 'shape' => 'round'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $families->id, 'name' => 'F2', 'min_seats' => 1, 'seats' => 2, 'kind' => 'individuals'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $families->id, 'name' => 'F3', 'min_seats' => 8, 'seats' => 4])->assertSessionHasErrors('min_seats');
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $families->id, 'name' => 'طاولة 1', 'seats' => 4])->assertSessionHasErrors('name');
        $f1 = DiningTable::where(['branch_id' => $this->branch->id, 'name' => 'F1'])->sole();
        $this->assertSame([$first->id, 'families', 'round', 2, 6], [$f1->dining_floor_id, $f1->effectiveKind(), $f1->shape, $f1->min_seats, $f1->seats]);
        $this->assertSame('individuals', DiningTable::where(['branch_id' => $this->branch->id, 'name' => 'F2'])->sole()->effectiveKind());

        // مخطط نقطة البيع: الطابق والقسم والنوع والسعة، بترتيب الطوابق
        $tables = collect($this->posTables()->json('tables'));
        $this->assertSame('الطابق الأرضي', $tables->first()['floor']);
        $row = $tables->firstWhere('name', 'F1');
        $this->assertSame(['الطابق الأول', 'قسم العائلات', 'families', 'families', 2, 6], [$row['floor'], $row['section'], $row['kind'], $row['section_kind'], $row['min_seats'], $row['seats']]);
        $this->assertSame('individuals', $tables->firstWhere('name', 'F2')['kind']);

        // الصفحة: تبويب الطابق وأقسامه
        $this->actingAs($this->owner)->get(route('restaurant.tables.index', ['branch' => $this->branch->id, 'floor' => $first->public_id]))->assertOk()
            ->assertSee('الطابق الأول')->assertSee('قسم العائلات')->assertSee('F1')->assertSee('عائلات')->assertSee('السعة <bdi dir="ltr">2–6</bdi>', false);

        // القسم الذي فيه طاولات لا يُحذف، ونقله إلى طابق آخر ينقل طاولاته، والقسم الموقوف لا تظهر طاولاته في نقطة البيع
        $this->actingAs($this->owner)->delete(route('restaurant.tables.sections.destroy', $families))->assertSessionHas('error');
        $this->actingAs($this->owner)->delete(route('restaurant.tables.floors.destroy', $first))->assertSessionHas('error');
        $this->actingAs($this->owner)->put(route('restaurant.tables.sections.update', $families), ['dining_floor_id' => $ground->id, 'name' => 'قسم العائلات', 'kind' => 'families'])->assertSessionHasNoErrors();
        $this->assertSame($ground->id, $f1->fresh()->dining_floor_id);
        $this->actingAs($this->owner)->put(route('restaurant.tables.sections.update', $families), ['dining_floor_id' => $ground->id, 'name' => 'قسم العائلات', 'kind' => 'families', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertNull(collect($this->posTables()->json('tables'))->firstWhere('name', 'F1'));
        // الطابق الفارغ يُحذف
        $this->actingAs($this->owner)->delete(route('restaurant.tables.floors.destroy', $first))->assertSessionHas('status');
        $this->assertNull($first->fresh());
    }

    public function test_bulk_creation_names_and_skips_existing(): void
    {
        $this->restaurant();
        $section = DiningSection::where('branch_id', $this->branch->id)->sole();
        $this->actingAs($this->owner)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'T', 'from' => 11, 'to' => 20, 'min_seats' => 2, 'seats' => 4, 'kind' => 'families'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $made = DiningTable::where('branch_id', $this->branch->id)->where('name', 'like', 'T%')->orderBy('sort')->get();
        $this->assertSame(['T11', 'T12', 'T13', 'T14', 'T15', 'T16', 'T17', 'T18', 'T19', 'T20'], $made->pluck('name')->all());
        $this->assertTrue($made->every(fn ($t) => $t->seats === 4 && $t->min_seats === 2 && $t->kind === 'families' && $t->dining_section_id === $section->id));

        // البادئة العربية بمسافة، والموجود يُتخطى ويُذكر
        $this->actingAs($this->owner)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'طاولة', 'from' => 9, 'to' => 12, 'seats' => 4])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'أُضيفت 2 طاولة') && str_contains($m, 'طاولة 9، طاولة 10'));
        $this->assertTrue(DiningTable::where(['branch_id' => $this->branch->id, 'name' => 'طاولة 12'])->exists());

        // الحد 200 في المرة، و«إلى» لا يسبق «من»
        $this->actingAs($this->owner)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'X', 'from' => 1, 'to' => 500, 'seats' => 4])->assertSessionHasErrors('to');
        $this->actingAs($this->owner)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'X', 'from' => 5, 'to' => 2, 'seats' => 4])->assertSessionHasErrors('to');
        // قسم منشأة أخرى ممنوع
        $other = User::where('email', 'restaurant@sabeel.test')->firstOrFail(); // مطعم منشأة أخرى
        $this->actingAs($other)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'Z', 'from' => 1, 'to' => 2, 'seats' => 4])->assertNotFound();
    }

    public function test_suggestion_prefers_matching_kind_then_smallest_fit(): void
    {
        $t = fn ($id, $min, $max, $kind) => ['id' => $id, 'min_seats' => $min, 'seats' => $max, 'kind' => $kind];
        $tables = [$t(1, 1, 8, 'mixed'), $t(2, 2, 4, 'mixed'), $t(3, 2, 6, 'families'), $t(4, 1, 2, 'individuals')];
        $this->assertSame(3, DiningLayout::suggest($tables, 4, 'families')['id']);
        $this->assertSame(2, DiningLayout::suggest($tables, 4, null)['id']);
        $this->assertSame(4, DiningLayout::suggest($tables, 2, 'individuals')['id']);
        $this->assertSame(2, DiningLayout::suggest($tables, 4, 'families', [3])['id']); // المطابقة مشغولة: أصغر مختلطة
        $this->assertNull(DiningLayout::suggest($tables, 12, null));
    }

    public function test_menu_lists_tables_with_floor_and_section(): void
    {
        $this->restaurant();
        MenuOrdering::save($this->branch, ['dine_in' => ['on' => 1]]);
        $this->branch->save();
        $table = DiningTable::where(['branch_id' => $this->branch->id, 'name' => 'طاولة 3'])->sole();
        $menu = MenuOrdering::forMenu($this->branch->fresh());
        $row = collect($menu['tables'])->firstWhere('id', $table->id);
        $this->assertSame(['الطابق الأرضي', 'الصالة', 'mixed', 4], [$row['floor'], $row['section'], $row['kind'], $row['seats']]);
        // قائمة رمز الطاولة تعرض الاسم مع الطابق والقسم
        $this->get(route('table.menu', $table->qr_token))->assertOk()->assertSee('Table 3 · Ground floor · Main hall');
    }

    /** الترحيل: المنطقة النصية القديمة تصير أقسامًا في طابق «الصالة الرئيسية» بلا فقد (على قاعدة SQLite منفصلة) */
    public function test_migration_turns_areas_into_sections(): void
    {
        config(['database.connections.migtest' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        // الجدول بشكله قبل الترحيل فقط (لا تُشغَّل كل الترحيلات: ذاكرة المجموعة الكاملة)
        $db = DB::connection('migtest');
        $schema = $db->getSchemaBuilder();
        foreach (['establishments', 'branches'] as $parent) {
            $schema->create($parent, fn (Blueprint $t) => $t->id());
        }
        $schema->create('dining_tables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id');
            $t->foreignId('branch_id');
            $t->string('name', 60);
            $t->string('area', 60)->nullable();
            $t->unsignedSmallInteger('seats')->default(4);
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('qr_token', 40)->nullable();
            $t->timestamps();
        });
        $row = fn ($branch, $name, $area, $sort) => ['establishment_id' => 1, 'branch_id' => $branch, 'name' => $name, 'area' => $area, 'seats' => 4, 'sort' => $sort, 'is_active' => 1, 'qr_token' => str_repeat((string) $sort, 32)];
        $db->table('dining_tables')->insert([
            $row(1, 'طاولة 1', 'الصالة', 1), $row(1, 'طاولة 2', 'قسم العائلات', 2), $row(1, 'طاولة 3', null, 3), $row(1, 'طاولة 4', 'قسم العائلات', 4),
            $row(2, 'A1', 'الجلسات الخارجية', 5),
        ]);

        $this->artisan('migrate', ['--database' => 'migtest', '--path' => 'database/migrations/2027_04_17_000000_create_dining_floors_and_sections.php', '--force' => true])->assertSuccessful();
        $this->assertFalse($schema->hasColumn('dining_tables', 'area'));
        $floors = $db->table('dining_floors')->orderBy('id')->get();
        $this->assertSame([[1, 'الصالة الرئيسية'], [2, 'الصالة الرئيسية']], $floors->map(fn ($f) => [(int) $f->branch_id, $f->name])->all());
        $sections = $db->table('dining_sections')->where('branch_id', 1)->orderBy('sort')->get();
        $this->assertSame([['الصالة', 'mixed'], ['قسم العائلات', 'families']], $sections->map(fn ($s) => [$s->name, $s->kind])->all());
        // كل طاولة في قسمها وطابق فرعها، والفارغة في «الصالة»
        $place = $db->table('dining_tables')->join('dining_sections as s', 's.id', '=', 'dining_tables.dining_section_id')->orderBy('dining_tables.sort')
            ->select('dining_tables.name as t', 's.name as s')->pluck('s', 't')->all();
        $this->assertSame(['طاولة 1' => 'الصالة', 'طاولة 2' => 'قسم العائلات', 'طاولة 3' => 'الصالة', 'طاولة 4' => 'قسم العائلات', 'A1' => 'الجلسات الخارجية'], $place);
        $this->assertSame(0, $db->table('dining_tables')->whereNull('dining_floor_id')->count());
        $this->assertSame(5, $db->table('dining_tables')->count());
        DB::purge('migtest');
    }
}
