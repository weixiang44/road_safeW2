<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class UserManagementController extends Controller
{
   

public function index(Request $request)
{
    $search = trim($request->query('search', ''));

    $query = DB::connection('users')
    ->table('USERS')
    ->join('ROLE', 'USERS.role_id', '=', 'ROLE.role_id')
    ->select(
        'USERS.user_id',
        'USERS.full_name',
        'USERS.account_status',
        'USERS.role_id',
        'ROLE.role_name',
        'USERS.created_at'
    )
    ->whereNull('USERS.deleted_at');

    if ($search !== '') {
        $query->where(function ($q) use ($search) {
            $q->where('USERS.full_name', 'LIKE', "%{$search}%")
                ->orWhere('USERS.user_id', 'LIKE', "%{$search}%");
        });
    }

    $users = $query
        ->orderBy('USERS.created_at', 'desc')
        ->paginate(10)
        ->withQueryString();

    return view('it.users', compact('users', 'search'));
}

public function show(string $userId)
{
    $user = DB::connection('users')
        ->table('USERS')
        ->join('ROLE', 'USERS.role_id', '=', 'ROLE.role_id')
        ->select(
            'USERS.user_id',
            'USERS.full_name',
            'USERS.email',
            'USERS.phone_number',
            'USERS.account_status',
            'USERS.role_id',
            'USERS.created_at',
            'ROLE.role_name'
        )
        ->where('USERS.user_id', $userId)
        ->whereNull('USERS.deleted_at')
        ->first();

    if (!$user) {
        abort(404, 'User not found.');
    }

    return view('it.user-manage', compact('user'));
}

    public function update(Request $request, string $userId)
    {
        $data = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150'],
            'phone_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'account_status' => ['sometimes', 'required', 'in:Active,Pending,Suspended'],
            'role_id' => ['sometimes', 'required', 'exists:users.ROLE,role_id'],
        ]);

        if (empty($data)) {
            return back()->withErrors([
                'update' => 'No information was provided to update.'
            ]);
        }

        $db = DB::connection('users');

        try {
            $db->transaction(function () use ($db, $data, $userId, $request) {
                $db->statement(
                    'SET @audit_user_id = ?, @audit_ip_address = ?',
                    [Auth::id(), $request->ip()]
                );

                $exists = $db->table('USERS')
    ->where('user_id', $userId)
    ->whereNull('deleted_at')
    ->exists();

if (!$exists) {
    throw new \RuntimeException('User not found or already deleted.');
}

                try {
                    $db->statement(
                        'CALL sp_update_user(?, ?, ?, ?, ?, ?)',
                        [
                            $userId,
                            $data['full_name'] ?? null,
                            $data['email'] ?? null,
                            $data['phone_number'] ?? null,
                            $data['account_status'] ?? null,
                            $data['role_id'] ?? null,
                        ]
                    );
                } finally {
                    $db->statement(
                        'SET @audit_user_id = NULL, @audit_ip_address = NULL'
                    );
                }
            });

            return back()->with('success', 'User updated successfully.');

        } catch (Throwable $e) {
            Log::error('User update failed', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'update' => 'Unable to update user. Please check the details and try again.'
            ]);
        }
    }


public function store(Request $request)
{
    $data = $request->validate([
        'user_id' => [
            'required',
            'string',
            'regex:/^[0-9]{6}-[0-9]{2}-[0-9]{4}$/',
            'unique:users.USERS,user_id',
        ],
        'full_name' => ['required', 'string', 'max:150'],
        'email' => ['required', 'email', 'max:150', 'unique:users.USERS,email'],
        'phone_number' => ['nullable', 'string', 'max:20'],
        'role_id' => ['required', 'exists:users.ROLE,role_id'],
    ]);

    $db = DB::connection('users');

    // Generate a temporary password.
    $temporaryPassword = Str::random(12);

    try {
        $db->transaction(function () use (
            $db, $data, $request, $temporaryPassword
        ) {
            $db->statement(
                'SET @audit_user_id = ?, @audit_ip_address = ?',
                [Auth::id(), $request->ip()]
            );

            try {
                $db->statement(
                    'CALL sp_insert_user(?, ?, ?, ?, ?, ?, ?)',
                    [
                        $data['user_id'],
                        $data['full_name'],
                        $data['email'],
                        Hash::make($temporaryPassword),
                        $data['phone_number'] ?? null,
                        'Active',
                        $data['role_id'],
                    ]
                );

                $db->table('USERS')
                    ->where('user_id', $data['user_id'])
                    ->update(['must_change_password' => true]);

            } finally {
                $db->statement(
                    'SET @audit_user_id = NULL, @audit_ip_address = NULL'
                );
            }
        });

        return back()->with([
            'success' => 'User account created successfully.',
            'temporary_password' => $temporaryPassword,
        ]);

    } catch (Throwable $e) {
        Log::error('User creation failed', [
            'user_id' => $data['user_id'],
            'error' => $e->getMessage(),
        ]);

        return back()->withErrors([
            'create' => 'Unable to create user account. Please try again.',
        ]);
    }
}


public function resetPassword(Request $request, string $userId)
{
    $db = DB::connection('users');
    $temporaryPassword = Str::random(12);

    try {
        $db->transaction(function () use (
            $db, $request, $userId, $temporaryPassword
        ) {
            $db->statement(
                'SET @audit_user_id = ?, @audit_ip_address = ?',
                [Auth::id(), $request->ip()]
            );

            try {
                $updated = $db->table('USERS')
                    ->where('user_id', $userId)
                    ->whereNull('deleted_at')
                    ->update([
                        'password' => Hash::make($temporaryPassword),
                        'must_change_password' => true,
                    ]);

                if ($updated === 0) {
                    throw new \RuntimeException(
                        'User account not found or already deleted.'
                    );
                }
            } finally {
                $db->statement(
                    'SET @audit_user_id = NULL, @audit_ip_address = NULL'
                );
            }
        });

        return back()->with([
            'success' => 'Password reset successfully.',
            'temporary_password' => $temporaryPassword,
        ]);

    } catch (Throwable $e) {
        Log::error('Password reset failed', [
            'user_id' => $userId,
            'error' => $e->getMessage(),
        ]);

        return back()->withErrors([
            'reset' => 'Unable to reset password. Please try again.',
        ]);
    }
}


public function toggleStatus(Request $request, string $userId)
{
    // Prevent the IT Officer from suspending their own account.
    if (Auth::id() === $userId) {
        return back()->withErrors([
            'status' => 'You cannot change your own account status.',
        ]);
    }

    $db = DB::connection('users');

    try {
        $db->transaction(function () use ($db, $request, $userId) {

            $db->statement(
                'SET @audit_user_id = ?, @audit_ip_address = ?',
                [Auth::id(), $request->ip()]
            );

            try {
                $user = $db->table('USERS')
    ->where('user_id', $userId)
    ->whereNull('deleted_at')
    ->lockForUpdate()
    ->first();

                if (!$user) {
                    throw new \RuntimeException('User not found.');
                }

                $newStatus = $user->account_status === 'Active'
                    ? 'Suspended'
                    : 'Active';

                $db->table('USERS')
                    ->where('user_id', $userId)
                    ->update([
                        'account_status' => $newStatus,
                    ]);

            } finally {
                $db->statement(
                    'SET @audit_user_id = NULL, @audit_ip_address = NULL'
                );
            }
        });

        return back()->with(
            'success',
            'User account status updated successfully.'
        );

    } catch (Throwable $e) {
        Log::error('User status update failed', [
            'user_id' => $userId,
            'error' => $e->getMessage(),
        ]);

        return back()->withErrors([
            'status' => 'Unable to update account status.',
        ]);
    }
}

public function destroy(string $userId)
{
    // Prevent IT Officer from deleting their own account
    if (Auth::id() === $userId) {
        return back()->with('error', 'You cannot delete your own account.');
    }

    $connection = DB::connection('users');

    $connection->beginTransaction();

    try {
        $user = $connection->table('USERS')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->first();

        if (!$user) {
            $connection->rollBack();

            return back()->with('error', 'User not found.');
        }

        // Set audit information for the database trigger
        $connection->statement(
            'SET @audit_user_id = ?, @audit_ip_address = ?',
            [Auth::id(), request()->ip()]
        );

        // Soft delete: keep the record, mark it as deleted
        $connection->table('USERS')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->update([
                'deleted_at' => now(),
            ]);

        $connection->statement(
            'SET @audit_user_id = NULL, @audit_ip_address = NULL'
        );

        $connection->commit();

        return redirect()
            ->route('it.users.index')
            ->with('success', 'User account deleted successfully.');
    } catch (\Throwable $e) {
        $connection->rollBack();

        return back()->with('error', 'Unable to delete user account.');
    }
}

}
