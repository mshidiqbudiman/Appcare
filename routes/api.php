<?php
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::post('/login', [ApiController::class,'login'])->name('login');
Route::post('/register', [UserController::class,'register'])->middleware('throttle:5,1')->name('register');
Route::middleware(['auth:sanctum',EnsureActiveUser::class])->group(function () {
    Route::post('/logout', [ApiController::class,'logout']);
    Route::get('/user', [ApiController::class,'user']);
    Route::get('/tickets', [ApiController::class,'tickets'])->name('tickets.index');
    Route::get('/tickets/summary', [ApiController::class,'ticketSummary']);
    Route::get('/tickets/search', [ApiController::class,'searchTickets'])->name('tickets.search');
    Route::post('/tickets', [ApiController::class,'createTicket'])->name('tickets.store');
    Route::get('/tickets/{ticket}', [ApiController::class,'ticket']);
    Route::patch('/tickets/{ticket}', [ApiController::class,'updateTicket'])->name('tickets.update');
    Route::patch('/tickets/{ticket}/assign', [ApiController::class,'assign'])->name('tickets.assign');
    Route::patch('/tickets/{ticket}/status', [ApiController::class,'status'])->name('tickets.status');
    Route::patch('/tickets/{ticket}/cancel', [ApiController::class,'cancel'])->name('tickets.cancel');
    Route::post('/tickets/{ticket}/logs', [ApiController::class,'createLog'])->name('tickets.logs.store');
    Route::get('/tickets/{ticket}/logs', [ApiController::class,'logs']);
    Route::post('/tickets/{ticket}/resolution', [ApiController::class,'resolution'])->name('tickets.resolution');
    Route::get('/categories', [ApiController::class,'categories']);
    Route::post('/categories', [ApiController::class,'createCategory'])->name('categories.store');
    Route::patch('/categories/{category}', [ApiController::class,'updateCategory'])->name('categories.update');
    Route::get('/knowledge-articles', [ApiController::class,'articles']);
    Route::post('/knowledge-articles', [ApiController::class,'createArticle'])->name('articles.store');
    Route::delete('/knowledge-articles/{article}', [ApiController::class,'deleteArticle'])->name('articles.destroy');
    Route::get('/reports', [ReportController::class,'index']);
    Route::get('/support-agents', [ApiController::class,'supportAgents']);
    Route::get('/users', [UserController::class,'index']);
    Route::post('/users', [UserController::class,'store']);
    Route::patch('/users/{user}', [UserController::class,'update']);
    Route::post('/users/{user}/roles', [UserController::class,'addRole']);
    Route::patch('/users/{user}/status', [UserController::class,'status']);
});
