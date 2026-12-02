<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! Schema::hasTable('email_settings')) {
            Schema::create('email_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_templates')) {
            Schema::create('email_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('slug', 160)->unique();
                $table->string('category', 60)->default('announcement');
                $table->string('subject', 255);
                $table->longText('body_html');
                $table->string('badge_text', 80)->nullable();
                $table->string('cta_text', 100)->nullable();
                $table->string('cta_url', 255)->nullable();
                $table->boolean('is_system_default')->default(false);
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_campaigns')) {
            Schema::create('email_campaigns', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('name', 180);
                $table->string('subject', 255);
                $table->longText('body_html');
                $table->string('badge_text', 80)->nullable();
                $table->string('cta_text', 100)->nullable();
                $table->string('cta_url', 255)->nullable();
                $table->unsignedBigInteger('template_id')->nullable()->index();
                $table->string('audience_type', 40)->default('all_eligible'); // all_eligible, active, verified, selected_users
                $table->json('selected_user_ids')->nullable();
                $table->boolean('is_marketing')->default(true);
                $table->string('status', 30)->default('draft')->index(); // draft, scheduled, sending, paused, quota_paused, completed, cancelled
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('paused_at')->nullable();
                $table->unsignedInteger('daily_limit_override')->nullable();
                $table->unsignedInteger('current_batch_number')->default(0);
                $table->unsignedInteger('total_recipients')->default(0);
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('delivered_count')->default(0);
                $table->unsignedInteger('pending_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->unsignedInteger('bounced_count')->default(0);
                $table->unsignedInteger('complained_count')->default(0);
                $table->unsignedInteger('skipped_count')->default(0);
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_campaign_recipients')) {
            Schema::create('email_campaign_recipients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('email_campaign_id')->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('email', 190)->index();
                $table->string('name', 160)->nullable();
                $table->string('status', 30)->default('pending')->index(); // pending, queued, sending, sent, delivered, bounced, complained, failed, skipped, cancelled
                $table->string('resend_email_id', 120)->nullable()->index();
                $table->unsignedInteger('batch_number')->default(0)->index();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->boolean('is_permanent_failure')->default(false);
                $table->timestamp('next_retry_at')->nullable()->index();
                $table->timestamp('sent_at')->nullable()->index();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->unique(['email_campaign_id', 'email'], 'uniq_campaign_recipient_email');
                $table->index(['email_campaign_id', 'status'], 'idx_campaign_status');
                $table->foreign('email_campaign_id')->references('id')->on('email_campaigns')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('email_queue_logs')) {
            Schema::create('email_queue_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('email_campaign_id')->nullable()->index();
                $table->unsignedBigInteger('email_campaign_recipient_id')->nullable()->index();
                $table->unsignedInteger('batch_number')->default(0);
                $table->string('event_type', 40)->index();
                $table->string('message', 500);
                $table->json('context')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (! Schema::hasTable('email_delivery_events')) {
            Schema::create('email_delivery_events', function (Blueprint $table) {
                $table->id();
                $table->string('resend_event_id', 140)->nullable()->unique();
                $table->string('resend_email_id', 120)->nullable()->index();
                $table->unsignedBigInteger('email_campaign_id')->nullable()->index();
                $table->unsignedBigInteger('email_campaign_recipient_id')->nullable()->index();
                $table->string('event_type', 60)->index();
                $table->string('recipient_email', 190)->nullable()->index();
                $table->json('payload')->nullable();
                $table->timestamp('event_at')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (! Schema::hasTable('email_suppressions')) {
            Schema::create('email_suppressions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('email', 190)->unique();
                $table->string('reason', 40)->default('unsubscribed')->index(); // unsubscribed, bounced, complained
                $table->timestamp('suppressed_at')->useCurrent();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('email_delivery_events');
        Schema::dropIfExists('email_queue_logs');
        Schema::dropIfExists('email_campaign_recipients');
        Schema::dropIfExists('email_campaigns');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('email_settings');
    }
};

