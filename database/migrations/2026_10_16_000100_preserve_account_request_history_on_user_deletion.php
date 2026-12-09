<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_access_requests', function (Blueprint $table): void {
            $table->string('requested_by_name')->nullable();
            $table->string('requested_by_email')->nullable();
            $table->string('reviewed_by_name')->nullable();
            $table->string('reviewed_by_email')->nullable();
        });

        DB::table('account_access_requests')
            ->leftJoin('users as requester', 'account_access_requests.requested_by', '=', 'requester.id')
            ->leftJoin('users as reviewer', 'account_access_requests.reviewed_by', '=', 'reviewer.id')
            ->select([
                'account_access_requests.id',
                'requester.name as requester_name',
                'requester.email as requester_email',
                'reviewer.name as reviewer_name',
                'reviewer.email as reviewer_email',
            ])
            ->orderBy('account_access_requests.id')
            ->each(function (object $request): void {
                DB::table('account_access_requests')
                    ->where('id', $request->id)
                    ->update([
                        'requested_by_name' => $request->requester_name,
                        'requested_by_email' => $request->requester_email,
                        'reviewed_by_name' => $request->reviewer_name,
                        'reviewed_by_email' => $request->reviewer_email,
                    ]);
            });

        Schema::table('account_access_requests', function (Blueprint $table): void {
            $table->dropForeign(['requested_by']);
            $table->unsignedBigInteger('requested_by')->nullable()->change();
            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('account_access_requests')->whereNull('requested_by')->exists()) {
            throw new RuntimeException(
                'Account request history references deleted users; restore those users before rolling back this migration.'
            );
        }

        Schema::table('account_access_requests', function (Blueprint $table): void {
            $table->dropForeign(['requested_by']);
            $table->unsignedBigInteger('requested_by')->nullable(false)->change();
            $table->foreign('requested_by')->references('id')->on('users')->cascadeOnDelete();
            $table->dropColumn([
                'requested_by_name',
                'requested_by_email',
                'reviewed_by_name',
                'reviewed_by_email',
            ]);
        });
    }
};
