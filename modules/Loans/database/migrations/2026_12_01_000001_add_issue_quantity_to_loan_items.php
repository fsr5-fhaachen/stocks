<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pieces of a bulk item in the contents of a box: how many leave at the issue. The rest stays here
 * and is taken out of the box (IssueLoan::leaveBehind()). Null: all pieces in the box.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_items', function (Blueprint $table) {
            $table->unsignedInteger('issue_quantity')->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('loan_items', function (Blueprint $table) {
            $table->dropColumn('issue_quantity');
        });
    }
};
