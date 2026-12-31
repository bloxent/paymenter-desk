<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bloxent_desk_topics', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10)->index();
            $table->string('code', 20)->nullable();
            $table->json('names')->nullable();
            $table->json('hints')->nullable();
            $table->string('department', 120)->nullable();
            $table->unsignedSmallInteger('hours')->default(48);
            $table->boolean('pauses')->default(false);
            $table->boolean('urgent')->default(false);
            $table->boolean('is_on')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_desk_cases', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 12)->unique();
            $table->char('key', 40);
            $table->string('kind', 10)->index();
            $table->foreignId('topic_id')->nullable()->constrained('ext_bloxent_desk_topics')->nullOnDelete();
            $table->string('state', 10)->default('new')->index();
            $table->string('subject', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('email', 190)->nullable()->index();
            $table->string('language', 12)->nullable();
            $table->string('about', 500)->nullable();
            $table->string('about_key', 190)->nullable()->index();
            $table->json('found')->nullable();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('main_id')->nullable()->constrained('ext_bloxent_desk_cases')->nullOnDelete();
            $table->boolean('urgent')->default(false);
            $table->boolean('asked')->default(false);
            $table->dateTime('due_at')->nullable()->index();
            $table->boolean('pauses')->default(false);
            $table->dateTime('paused_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->string('result', 12)->nullable();
            $table->boolean('objects')->default(false);
            $table->unsignedBigInteger('last')->default(0);
            $table->unsignedBigInteger('read_writer')->default(0);
            $table->unsignedBigInteger('read_customer')->default(0);
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->dateTime('first_at')->nullable();
            $table->dateTime('closed_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('ext_bloxent_desk_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('matter_id')->constrained('ext_bloxent_desk_cases')->cascadeOnDelete();
            $table->string('who', 10);
            $table->string('to', 10)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('text')->nullable();
            $table->json('more')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('ext_bloxent_desk_labels', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60);
            $table->string('look', 8)->default('plain');
            $table->decimal('paid', 14, 2)->nullable();
            $table->unsignedInteger('days')->nullable();
            $table->unsignedSmallInteger('late')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bloxent_desk_label_user', function (Blueprint $table): void {
            $table->foreignId('label_id')->constrained('ext_bloxent_desk_labels')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['label_id', 'user_id']);
        });
        Schema::create('ext_bloxent_desk_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('text');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_desk_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->text('text')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('matter_id')->nullable()->constrained('ext_bloxent_desk_cases')->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('maker_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable()->index();
            $table->string('again', 8)->nullable();
            $table->dateTime('done_at')->nullable()->index();
            $table->timestamps();
        });

        $n = 0;
        $row = fn (string $kind, string $code, int $hours = 48, bool $pauses = false, bool $urgent = false): array => ['kind' => $kind, 'code' => $code, 'hours' => $hours, 'pauses' => $pauses, 'urgent' => $urgent, 'sort' => ++$n, 'created_at' => now(), 'updated_at' => now()];
        DB::table('ext_bloxent_desk_topics')->insert([
            $row('contact', 'before'), $row('contact', 'bill'), $row('contact', 'help'), $row('contact', 'partner'), $row('contact', 'privacy'), $row('contact', 'other'),
            $row('report', 'phishing', 24, true, true), $row('report', 'malware', 24, true, true), $row('report', 'attack', 12, true, true), $row('report', 'spam', 24, true), $row('report', 'copyright', 72), $row('report', 'person', 48), $row('report', 'illegal', 24, true, true), $row('report', 'rest', 72),
        ]);
    }

    public function down(): void
    {
        foreach (['tasks', 'notes', 'label_user', 'labels', 'lines', 'cases', 'topics'] as $one) {
            Schema::dropIfExists("ext_bloxent_desk_$one");
        }
    }
};
