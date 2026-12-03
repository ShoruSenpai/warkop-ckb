<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReactivateEmployeeRequest;
use App\Http\Requests\StoreUserAccountRequest;
use App\Http\Resources\UserManagementAccountResource;
use App\Http\Resources\UserManagementEmployeeResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    public function __construct(private readonly UserManagementService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $accounts = User::query()
            ->with('employee')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => UserManagementAccountResource::collection($accounts)->resolve($request),
        ]);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $user->load('employee');

        return response()->json([
            'success' => true,
            'data' => (new UserManagementAccountResource($user))->resolve($request),
        ]);
    }

    public function inactiveEmployees(Request $request): JsonResponse
    {
        $employees = Employee::query()
            ->where('is_active', false)
            ->whereNull('user_id')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => UserManagementEmployeeResource::collection($employees)->resolve($request),
        ]);
    }

    public function store(StoreUserAccountRequest $request): JsonResponse
    {
        $user = $this->service->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Akun dan data karyawan berhasil dibuat.',
            'data' => (new UserManagementAccountResource($user))->resolve($request),
        ], 201);
    }

    public function reactivate(ReactivateEmployeeRequest $request, Employee $employee): JsonResponse
    {
        $user = $this->service->reactivate($employee->id, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Karyawan berhasil diaktifkan kembali dengan akun login baru.',
            'data' => (new UserManagementAccountResource($user))->resolve($request),
        ]);
    }

    public function resign(Request $request, User $user): JsonResponse
    {
        $username = $user->username;
        $employee = $this->service->resign($user->id);

        return response()->json([
            'success' => true,
            'message' => 'Akun login dihapus dan identitas karyawan dipertahankan.',
            'data' => [
                'deleted_user_id' => $user->id,
                'deleted_username' => $username,
                'employee' => (new UserManagementEmployeeResource($employee))->resolve($request),
            ],
        ]);
    }
}
