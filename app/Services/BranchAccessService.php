<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class BranchAccessService
{
    public function syncBranchFromEmail(User $user): ?int
    {
        $email = strtolower(trim((string) $user->email));

        if ($email === '') {
            return null;
        }

        $record = DB::table('branch_email_addresses')
            ->join('iprmsa_branches', 'iprmsa_branches.id', '=', 'branch_email_addresses.branch_id')
            ->whereRaw('LOWER(branch_email_addresses.email) = ?', [$email])
            ->where('iprmsa_branches.is_active', 1)
            ->select('branch_email_addresses.branch_id')
            ->first();

        if (! $record) {
            return null;
        }

        $exists = DB::table('branch_members')
            ->where('branch_id', $record->branch_id)
            ->where('user_id', $user->id)
            ->exists();

        if (! $exists) {
            DB::table('branch_members')->insert([
                'branch_id' => $record->branch_id,
                'user_id' => $user->id,
                'position' => 'Branch Staff',
                'is_lead' => 0,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return (int) $record->branch_id;
    }
}