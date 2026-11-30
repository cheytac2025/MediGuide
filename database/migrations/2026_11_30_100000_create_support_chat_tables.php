<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrator_support_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('offline');
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->unique('user_id');
            $table->index(['status', 'last_heartbeat_at'], 'admin_support_availability_heartbeat');
        });

        Schema::create('support_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('pending');
            $table->foreignId('assigned_admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handled_by', 16)->default('none');
            $table->string('subject', 255)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('human_requested_at')->nullable();
            $table->timestamp('awaiting_admin_until')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->string('escalation_reason', 255)->nullable();
            $table->timestamp('ai_failed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->index(['patient_user_id', 'status']);
            $table->index(['status', 'last_message_at']);
            $table->index(['assigned_admin_user_id', 'status']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_conversation_id')->constrained('support_conversations')->cascadeOnDelete();
            $table->string('sender_type', 16);
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->uuid('client_message_id')->nullable();
            $table->boolean('is_visible_to_patient')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['support_conversation_id', 'client_message_id'], 'support_messages_conversation_client_unique');
            $table->index(['support_conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_conversations');
        Schema::dropIfExists('administrator_support_availability');
    }
};
