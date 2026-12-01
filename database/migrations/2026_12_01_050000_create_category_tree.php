<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * شجرة التصنيفات (TAS-2798): صورة لكل تصنيف، وجدول إغلاق (closure table) يربط كل تصنيف بكل أسلافه،
 * فيُجلب التصنيف وكل ما تحته باستعلام واحد مفهرس مهما كان العمق، بلا استعلام تكراري.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $t) {
            $t->string('image_path')->nullable();
            $t->unsignedSmallInteger('depth')->default(0);
        });

        Schema::create('category_closure', function (Blueprint $t) {
            $t->foreignId('ancestor_id')->constrained('categories')->cascadeOnDelete();
            $t->foreignId('descendant_id')->constrained('categories')->cascadeOnDelete();
            $t->unsignedSmallInteger('depth');
            $t->primary(['ancestor_id', 'descendant_id']);
            $t->index(['descendant_id', 'depth']);
        });

        // التصنيفات القائمة: سلسلة الأسلاف من parent_id (مع حماية من حلقة قديمة إن وُجدت)
        $parents = DB::table('categories')->pluck('parent_id', 'id')->all();
        $rows = [];
        foreach ($parents as $id => $parent) {
            $chain = [$id];
            while ($parent && ! in_array($parent, $chain, true) && array_key_exists($parent, $parents)) {
                $chain[] = $parent;
                $parent = $parents[$parent];
            }
            if ($parent && in_array($parent, $chain, true)) {
                DB::table('categories')->where('id', end($chain))->update(['parent_id' => null]);
            }
            foreach ($chain as $depth => $ancestor) {
                $rows[] = ['ancestor_id' => $ancestor, 'descendant_id' => $id, 'depth' => $depth];
            }
            if (count($chain) > 1) {
                DB::table('categories')->where('id', $id)->update(['depth' => count($chain) - 1]);
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('category_closure')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_closure');
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn(['image_path', 'depth']));
    }
};
