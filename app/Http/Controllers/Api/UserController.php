<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    /** People the signed-in user may choose as a company's owner. Open to every role. */
    public function assignable(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->assignableOwners()->get()->map(UserResource::ref(...))]);
    }

    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::with('manager:id,name')->orderBy('name')->get());
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = User::create($request->userData());

        return (new UserResource($user->load('manager:id,name')))->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user->update($request->userData());

        // Signed out everywhere at once. After an admin resets a password, old sessions must not live on.
        if (! $user->is_active || $user->wasChanged('password')) {
            $user->tokens()
                ->when($user->is($request->user()), fn ($q) => $q->whereKeyNot($request->user()->currentAccessToken()->id))
                ->delete();
        }

        return new UserResource($user->load('manager:id,name'));
    }

    /** Only an account that was never used, e.g. one created by mistake. Everyone else is deactivated, so past work keeps its name. */
    public function destroy(Request $request, User $user): Response
    {
        if ($user->is($request->user())) {
            throw new ConflictException(__('messages.users.delete_self'));
        }
        if ($user->hasRecords()) {
            throw new ConflictException(__('messages.users.has_records', ['name' => $user->name]));
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}
