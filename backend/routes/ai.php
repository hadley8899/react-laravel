<?php

use App\Http\Middleware\EnsureConnectorAccountAllowed;
use App\Mcp\Servers\AppServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

// Discovery metadata and client registration. Registration is public, so it is rate limited.
Route::middleware('throttle:20,1,mcp-oauth')->group(fn () => Mcp::oauthRoutes());

Mcp::web('/mcp', AppServer::class)
    ->middleware(['auth:mcp', CheckToken::using('mcp:use'), EnsureConnectorAccountAllowed::class, 'throttle:120,1,mcp']);
