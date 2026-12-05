<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المراسلة (TAS-2916): محادثات التاجر مع عملائه (channel=customer) وتذاكر دعم المنصة (channel=support)،
 * ورسائلها بمرفقاتها، والردود الجاهزة لكل منشأة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 16); // customer | support
            $t->foreignId('online_store_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject', 160);
            $t->string('status', 16)->default('open'); // open | closed
            $t->string('category', 30)->nullable();
            $t->string('priority', 10)->default('normal');
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('access_token', 40)->unique();
            $t->string('last_sender', 16)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->unsignedInteger('merchant_unread')->default(0);
            $t->unsignedInteger('other_unread')->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'channel', 'status', 'last_message_at'], 'conv_est_channel_status_idx');
            $t->index(['channel', 'status', 'last_message_at'], 'conv_channel_status_idx');
        });

        Schema::create('conversation_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $t->string('sender', 16); // customer | merchant | platform | system
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body')->nullable();
            $t->json('attachments')->nullable();
            $t->timestamps();
            $t->index(['conversation_id', 'id']);
        });

        Schema::create('message_templates', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('title', 80);
            $t->text('body');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
