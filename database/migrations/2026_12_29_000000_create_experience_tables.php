<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('experience_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('city');
            $table->date('date')->index();
            $table->dateTime('synced_at');

            $table->unique(['provider', 'city', 'date']);
        });

        Schema::create('experiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('experience_snapshot_id')->index()->constrained()->cascadeOnDelete();
            $table->text('title')->nullable();
            $table->text('url')->nullable();
            $table->text('location')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->text('image')->nullable();
            $table->integer('price_from')->nullable()->comment('In centavos.');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('experiences');
        Schema::dropIfExists('experience_snapshots');
    }
};
