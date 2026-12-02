<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\UserResource;
use Illuminate\Http\Request;

class MeController extends ApiController
{
    /**
     * The token's owner, roles and permissions, so a client can tell which endpoints it may call.
     */
    public function __invoke(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
