<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests of the public page (documentation/CATALOG.md): sent by guests, confirmed by a link in an
 * e-mail, then accepted (a draft loan) or declined by a member. Only the hash of the link token is
 * stored. Unconfirmed and declined requests are deleted after some days (catalog:prune).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('portal', 10);
            $table->string('status', 12)->index();
            $table->string('name', 150);
            $table->string('email', 150);
            $table->string('phone', 50);
            $table->foreignId('faculty_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('council_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_external')->default(false);
            $table->string('purpose', 200);
            $table->text('free_text')->nullable();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->char('token_hash', 64);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('privacy_accepted_at');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decline_reason')->nullable();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('catalog_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('catalog_requests')->cascadeOnDelete();
            // the first piece of a kind of equal single items, a bulk item or a box; null once deleted
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            // name when sent, so the request stays readable when the item changes
            $table->string('name', 150);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_request_items');
        Schema::dropIfExists('catalog_requests');
    }
};
