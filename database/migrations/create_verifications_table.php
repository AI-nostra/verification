<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verifications', function (Blueprint $table): void {
            $table->id();
            $table->string('verifiable_type');
            $table->string('verifiable_id', 64); // works for integer, UUID and ULID keys
            $table->string('aspect', 64)->nullable();
            $table->string('status', 16);
            $table->string('method', 64);
            $table->string('requested_by')->nullable();
            $table->string('verified_by')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->json('evidence')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['verifiable_type', 'verifiable_id', 'aspect']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verifications');
    }
};
