<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// models
use App\Models\User;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            "email" => "required|email",
            "password" => "required",
            "device_name" => "required|string|in:web,mobile",
            "device_id" => "nullable|uuid",
            "replace_session" => "sometimes|boolean",
        ]);

        $credentials = [
            "email" => $request->input("email"),
            "password" => $request->input("password"),
        ];
        $user = User::where("email", $credentials["email"])->first();

        if (!$user || !Hash::check($credentials["password"], $user->password)) {
            return response()->json(
                [
                    "success" => false,
                    "message" => "The provided credentials are incorrect.",
                ],
                401,
            );
        }

        if ($user->role === "employee") {
            if ($request->input("device_name") !== "mobile") {
                throw ValidationException::withMessages([
                    "device_name" => "Employee API login requires a mobile device.",
                ]);
            }

            if (!$request->filled("device_id")) {
                throw ValidationException::withMessages([
                    "device_id" => "A valid installation UUID is required for Employee mobile login.",
                ]);
            }
        }

        $result = DB::transaction(function () use ($request, $credentials, $user) {
            $user = User::query()->lockForUpdate()->find($user->id);

            if (!$user || !Hash::check($credentials["password"], $user->password)) {
                return response()->json(
                    [
                        "success" => false,
                        "message" => "The provided credentials are incorrect.",
                    ],
                    401,
                );
            }

            if (
                $user->role === "employee" &&
                ($request->input("device_name") !== "mobile" || !$request->filled("device_id"))
            ) {
                throw ValidationException::withMessages([
                    "device_name" => "Employee API login requires a mobile device and installation UUID.",
                ]);
            }

            $employee = $user->employee()->lockForUpdate()->first();

            if ($user->role === "employee" && (!$employee || !$employee->is_active)) {
                return response()->json(
                    [
                        "success" => false,
                        "message" => "Employee account is not active or has no Employee profile.",
                    ],
                    403,
                );
            }

            $deviceName = $request->input("device_name");
            $abilities = match ($user->role) {
                "owner" => ["*"],
                "admin" => [
                    "manage:products",
                    "manage:purchases",
                    "manage:orders",
                    "manage:attendance",
                ],
                "employee" => ["attendance:submit", "attendance:read"],
                "cashier" => ["pos:submit", "pos:read"],
                default => [],
            };

            if ($user->role === "employee" && $deviceName === "mobile") {
                $installationId = Str::lower((string) $request->input("device_id"));
                $tokenName = "mobile:{$installationId}";
                $activeTokens = $this->activeEmployeeMobileTokens($user);
                $hasConflictingSession = $activeTokens->get()->contains(
                    fn($token): bool => $token->name === "mobile" || $token->name !== $tokenName,
                );

                if ($hasConflictingSession && !$request->boolean("replace_session")) {
                    return response()->json(
                        [
                            "success" => false,
                            "code" => "ACTIVE_SESSION_EXISTS",
                            "message" => "Akun sedang digunakan pada perangkat lain.",
                        ],
                        409,
                    );
                }

                if ($request->boolean("replace_session")) {
                    $this->employeeMobileTokens($user)->delete();
                } else {
                    $user->tokens()->where("name", $tokenName)->delete();
                }
            } elseif ($user->role === "cashier") {
                if ($request->filled("device_id")) {
                    $installationId = Str::lower((string) $request->input("device_id"));
                    $tokenName = "cashier:{$installationId}";
                    $user->tokens()->where("name", $tokenName)->delete();
                } else {
                    $tokenName = "cashier:" . Str::uuid();
                }
            } else {
                $tokenName = $deviceName;
                $user->tokens()->where("name", $deviceName)->delete();
            }

            $token = $user->createToken($tokenName, $abilities)->plainTextToken;

            return [
                "token" => $token,
                "user" => $user->load("employee"),
            ];
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json(
            [
                "success" => true,
                "message" => "Login success.",
                "data" => [
                    "token" => $result["token"],
                    "user" => [
                        "id" => $result["user"]->id,
                        "username" => $result["user"]->username,
                        "email" => $result["user"]->email,
                        "role" => $result["user"]->role,
                        "employee_info" => $result["user"]->employee
                            ? [
                                "employee_code" => $result["user"]->employee->employee_code,
                                "full_name" => $result["user"]->employee->full_name,
                                "position" => $result["user"]->employee->position,
                            ]
                            : null,
                    ],
                ],
            ],
            200,
        );
    }

    private function employeeMobileTokens(User $user)
    {
        return $user->tokens()->where(function ($query): void {
            $query->where("name", "mobile")->orWhere("name", "like", "mobile:%");
        });
    }

    private function activeEmployeeMobileTokens(User $user)
    {
        $query = $this->employeeMobileTokens($user)
            ->where(function ($query): void {
                $query->whereNull("expires_at")->orWhere("expires_at", ">", now());
            });

        if (is_numeric(config("sanctum.expiration"))) {
            $query->where("created_at", ">", now()->subMinutes((int) config("sanctum.expiration")));
        }

        return $query;
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if ($token && !($token instanceof \Laravel\Sanctum\TransientToken)) {
            $token->delete();
        }

        return response()->json(
            [
                "success" => true,
                "message" => "Logout success.",
            ],
            200,
        );
    }
}
