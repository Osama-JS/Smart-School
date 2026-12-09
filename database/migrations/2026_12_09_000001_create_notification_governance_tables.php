<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_sender_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->unique()->constrained('roles')->cascadeOnDelete();
            $table->json('allowed_target_types')->nullable();
            $table->json('allowed_target_roles')->nullable();
            $table->string('audience_scope', 30)->default('branch');
            $table->json('allowed_channels')->nullable();
            $table->json('allowed_types')->nullable();
            $table->unsignedInteger('max_recipients_without_approval')->nullable();
            $table->unsignedInteger('daily_quota')->nullable();
            $table->string('requires_approval', 20)->default('by_rules');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('notification_approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->unsignedInteger('priority')->default(100)->index();
            $table->json('conditions');
            $table->boolean('is_fallback')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_approval_rule_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_rule_id')->constrained('notification_approval_rules')->cascadeOnDelete();
            $table->unsignedTinyInteger('step_order')->default(1);
            $table->string('title')->nullable();
            $table->string('approver_type', 30);
            $table->string('approver_value')->nullable();
            $table->string('decision_mode', 15)->default('any');
            $table->unsignedSmallInteger('sla_hours')->nullable();
            $table->string('timeout_action', 20)->default('escalate');
            $table->string('escalate_to_type', 30)->nullable();
            $table->string('escalate_to_value')->nullable();
            $table->timestamps();

            $table->unique(['approval_rule_id', 'step_order'], 'notif_rule_steps_unique');
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('name');
            $table->string('category', 50)->default('general');
            $table->string('title');
            $table->text('message');
            $table->string('type', 20)->default('general');
            $table->json('default_channels')->nullable();
            $table->json('variables')->nullable();
            $table->boolean('is_pre_approved')->default(false);
            $table->boolean('lock_content')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_campaigns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('source', 20)->default('manual');
            $table->string('auto_type_key', 60)->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->foreign('template_id')->references('id')->on('notification_templates')->nullOnDelete();
            $table->string('title');
            $table->text('message');
            $table->string('type', 20)->default('general');
            $table->string('target_type', 30)->default('all');
            $table->string('target_role')->nullable();
            $table->json('target_payload')->nullable();
            $table->json('channels');
            $table->string('status', 30)->default('draft')->index();
            $table->unsignedInteger('estimated_recipients')->default(0);
            $table->string('content_hash', 64)->nullable();
            $table->unsignedBigInteger('approval_rule_id')->nullable();
            $table->foreign('approval_rule_id')->references('id')->on('notification_approval_rules')->nullOnDelete();
            $table->unsignedTinyInteger('current_step')->nullable();
            $table->boolean('is_emergency')->default(false);
            $table->text('emergency_reason')->nullable();
            $table->unsignedBigInteger('emergency_reviewed_by')->nullable();
            $table->timestamp('emergency_reviewed_at')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('recalled_at')->nullable();
            $table->unsignedBigInteger('recalled_by')->nullable();
            $table->text('recall_reason')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'notif_campaigns_branch_status_idx');
            $table->index(['created_by', 'status'], 'notif_campaigns_creator_status_idx');
        });

        Schema::create('notification_approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('notification_campaigns')->cascadeOnDelete();
            $table->unsignedTinyInteger('step_order');
            $table->string('title')->nullable();
            $table->string('approver_type', 30);
            $table->string('approver_value')->nullable();
            $table->string('decision_mode', 15)->default('any');
            $table->string('status', 20)->default('waiting')->index();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('on_behalf_of')->nullable();
            $table->foreign('on_behalf_of')->references('id')->on('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'step_order'], 'notif_approval_steps_campaign_idx');
            $table->index(['status', 'due_at'], 'notif_approval_steps_due_idx');
        });

        Schema::create('notification_approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->foreignId('delegator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('reason')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['delegator_id', 'is_active', 'starts_at', 'ends_at'], 'notif_delegations_lookup_idx');
        });

        Schema::create('notification_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('notification_campaigns')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('action', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['campaign_id', 'created_at'], 'notif_audit_campaign_idx');
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('notification_campaigns')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('status', 20)->default('pending')->index();
            $table->text('error')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'channel', 'status'], 'notif_deliveries_campaign_idx');
            $table->index(['user_id', 'channel'], 'notif_deliveries_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_audit_logs');
        Schema::dropIfExists('notification_approval_delegations');
        Schema::dropIfExists('notification_approval_steps');
        Schema::dropIfExists('notification_campaigns');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('notification_approval_rule_steps');
        Schema::dropIfExists('notification_approval_rules');
        Schema::dropIfExists('notification_sender_policies');
    }
};
