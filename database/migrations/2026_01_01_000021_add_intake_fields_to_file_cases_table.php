<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_cases', function (Blueprint $table) {
            // Captured by Front Desk at intake — see the client's narrative:
            // "whose name the file is coming in, who sourced it, customer
            // name, what type of loan."
            $table->string('loan_type')->nullable()->after('property_type');
            $table->string('sourcing_channel')->nullable()->after('loan_type'); // e.g. "Bank DSA", "Walk-in", "Branch Referral"
            $table->string('sourced_by')->nullable()->after('sourcing_channel'); // person/agent name, free text
            $table->foreignId('front_desk_user_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        Schema::table('file_documents', function (Blueprint $table) {
            $table->timestamp('requested_at')->nullable()->after('is_received');
            $table->timestamp('client_notified_at')->nullable()->after('requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('file_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('front_desk_user_id');
            $table->dropColumn(['loan_type', 'sourcing_channel', 'sourced_by']);
        });

        Schema::table('file_documents', function (Blueprint $table) {
            $table->dropColumn(['requested_at', 'client_notified_at']);
        });
    }
};
