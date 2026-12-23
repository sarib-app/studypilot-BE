<?php

use App\Http\Controllers\Api\Admin\AiQuestionController as AdminAiQuestionController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Api\Admin\LearningContentController as AdminLearningContentController;
use App\Http\Controllers\Api\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Api\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Api\Admin\SubjectController as AdminSubjectController;
use App\Http\Controllers\Api\Admin\TopicController as AdminTopicController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BadgeController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DocumentHighlightController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\LearnController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\SessionController;
use App\Models\Subject;
use Illuminate\Support\Facades\Route;

// Admin-managed subject list — no admin CMS until Phase 4, so this just reads the seeded set.
Route::get('/subjects', fn () => Subject::whereNull('user_id')->get(['id', 'name', 'color_key']));

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
Route::post('/auth/google', [AuthController::class, 'googleSignIn']);
Route::post('/auth/apple', [AuthController::class, 'appleSignIn']);

// Short-lived signed link so a PDF can be opened with Linking.openURL (the system viewer
// can't attach a Bearer token) — the signature itself is the access control, minted only
// from the authenticated /documents list below, so there's no separate ownership check here.
Route::get('/documents/{document}/public-download', [DocumentController::class, 'publicDownload'])
    ->name('documents.public-download')
    ->middleware('signed');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::delete('/account', [AuthController::class, 'deleteAccount']);

    Route::get('/me', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/onboarding/subjects', [ProfileController::class, 'updateSubjects']);
    Route::put('/onboarding/goal', [ProfileController::class, 'updateGoal']);
    Route::put('/settings/reminders', [ProfileController::class, 'updateReminderSettings']);
    Route::put('/settings/notifications', [ProfileController::class, 'updateNotificationSettings']);

    Route::get('/home', [HomeController::class, 'index']);
    Route::get('/progress', [ProgressController::class, 'index']);

    Route::get('/sessions', [SessionController::class, 'index']);
    Route::post('/sessions', [SessionController::class, 'store']);
    Route::get('/sessions/history', [SessionController::class, 'history']);
    Route::get('/sessions/active', [SessionController::class, 'active']);
    Route::post('/sessions/copy-last-week', [SessionController::class, 'copyLastWeek']);
    Route::get('/sessions/{session}', [SessionController::class, 'show']);
    Route::put('/sessions/{session}', [SessionController::class, 'update']);
    Route::delete('/sessions/{session}', [SessionController::class, 'destroy']);
    Route::post('/sessions/{session}/start', [SessionController::class, 'start']);
    Route::post('/sessions/{session}/complete', [SessionController::class, 'complete']);
    Route::post('/sessions/{session}/reflect', [SessionController::class, 'reflect']);

    Route::get('/subjects/{subject}/topics', [LearnController::class, 'topics']);
    Route::get('/subjects/{subject}/questions-count', [LearnController::class, 'questionPoolSize']);
    Route::get('/topics/{topic}/content', [LearnController::class, 'content']);
    Route::get('/content/{content}/download', [LearnController::class, 'downloadContent']);

    Route::post('/quizzes', [QuizController::class, 'store']);
    Route::get('/quizzes/history', [QuizController::class, 'history']);
    Route::get('/quizzes/{quiz}', [QuizController::class, 'show']);
    Route::put('/quizzes/{quiz}/answers', [QuizController::class, 'answer']);
    Route::post('/quizzes/{quiz}/submit', [QuizController::class, 'submit']);

    Route::get('/badges', [BadgeController::class, 'index']);

    Route::get('/ai/usage', [AiController::class, 'usage']);
    Route::post('/ai/ask', [AiController::class, 'ask']);
    Route::post('/ai/notes', [AiController::class, 'saveNote']);
    Route::post('/ai/quiz', [AiController::class, 'generateQuiz']);

    Route::get('/documents', [DocumentController::class, 'index']);
    Route::post('/documents', [DocumentController::class, 'store']);
    Route::put('/documents/{document}', [DocumentController::class, 'update']);
    Route::get('/documents/{document}/download', [DocumentController::class, 'download']);
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
    Route::get('/documents/{document}/highlights', [DocumentHighlightController::class, 'index']);
    Route::post('/documents/{document}/highlights', [DocumentHighlightController::class, 'store']);
    Route::delete('/highlights/{highlight}', [DocumentHighlightController::class, 'destroy']);

    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('/subjects', [AdminSubjectController::class, 'index']);
        Route::post('/subjects', [AdminSubjectController::class, 'store']);
        Route::put('/subjects/{subject}', [AdminSubjectController::class, 'update']);
        Route::delete('/subjects/{subject}', [AdminSubjectController::class, 'destroy']);

        Route::get('/subjects/{subject}/topics', [AdminTopicController::class, 'index']);
        Route::post('/subjects/{subject}/topics', [AdminTopicController::class, 'store']);
        Route::put('/topics/{topic}', [AdminTopicController::class, 'update']);
        Route::delete('/topics/{topic}', [AdminTopicController::class, 'destroy']);

        Route::get('/topics/{topic}/content', [AdminLearningContentController::class, 'index']);
        Route::post('/topics/{topic}/content', [AdminLearningContentController::class, 'store']);
        Route::put('/content/{content}', [AdminLearningContentController::class, 'update']);
        Route::get('/content/{content}/download', [AdminLearningContentController::class, 'download']);
        Route::delete('/content/{content}', [AdminLearningContentController::class, 'destroy']);

        Route::get('/subjects/{subject}/questions', [AdminQuestionController::class, 'index']);
        Route::post('/subjects/{subject}/questions', [AdminQuestionController::class, 'store']);
        Route::post('/subjects/{subject}/questions/import', [AdminQuestionController::class, 'importCsv']);
        Route::post('/subjects/{subject}/questions/generate', [AdminAiQuestionController::class, 'generate']);
        Route::put('/questions/{question}', [AdminQuestionController::class, 'update']);
        Route::delete('/questions/{question}', [AdminQuestionController::class, 'destroy']);

        Route::get('/documents', [AdminDocumentController::class, 'index']);

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::get('/users/{user}', [AdminUserController::class, 'show']);
        Route::put('/users/{user}', [AdminUserController::class, 'update']);

        Route::get('/overview', [AdminDashboardController::class, 'overview']);

        Route::get('/profile', [AdminProfileController::class, 'show']);
        Route::put('/profile', [AdminProfileController::class, 'update']);
        Route::put('/profile/password', [AdminProfileController::class, 'updatePassword']);
    });
});
