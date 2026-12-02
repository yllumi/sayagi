<?php

use Webman\Route;
use Yllumi\Sayagi\app\controller\AuthController;
use Yllumi\Sayagi\app\controller\IndexController;
use Yllumi\Sayagi\app\controller\DashboardController;
use Yllumi\Sayagi\app\controller\UserController;
use Yllumi\Sayagi\app\controller\RoleController;
use Yllumi\Sayagi\app\controller\PrivilegeController;
use Yllumi\Sayagi\app\controller\SettingController;
use Yllumi\Sayagi\app\controller\RedisController;
use Yllumi\Sayagi\app\controller\PanelmenuController;
use Yllumi\Sayagi\app\controller\ProfileController;
use Yllumi\Sayagi\app\controller\EntryController;
use Yllumi\Sayagi\app\controller\CmsCollectionController;
use Yllumi\Sayagi\app\controller\CmsApiKeyController;
use Yllumi\Sayagi\app\controller\CmsApiController;
use Yllumi\Sayagi\app\middleware\CmsApiMiddleware;

\Yllumi\Sayagi\PageRouter::init();

Route::get('/panel/auth/login',     [AuthController::class, 'login']);
Route::post('/panel/auth/login',    [AuthController::class, 'doLogin']);
Route::get('/panel/auth/register',  [AuthController::class, 'register']);
Route::post('/panel/auth/register', [AuthController::class, 'doRegister']);
Route::get('/panel/auth/logout',    [AuthController::class, 'logout']);
Route::get('/panel/auth/captcha',   [AuthController::class, 'captcha']);
Route::get('/panel/auth/forgot',    [AuthController::class, 'forgot']);
Route::post('/panel/auth/forgot',   [AuthController::class, 'doForgot']);
Route::get('/panel/auth/reset',     [AuthController::class, 'reset']);
Route::post('/panel/auth/reset',    [AuthController::class, 'doReset']);

// Dashboard
Route::get('/panel', [IndexController::class, 'index']);
Route::get('/panel/dashboard', [DashboardController::class, 'index']);

// User CRUD
Route::get('/panel/user',  [UserController::class, 'index']);
Route::get('/panel/user/index',  [UserController::class, 'index']);
Route::get('/panel/user/data',   [UserController::class, 'data']);
Route::get('/panel/user/create', [UserController::class, 'create']);
Route::post('/panel/user/store', [UserController::class, 'store']);
Route::get('/panel/user/edit',   [UserController::class, 'edit']);
Route::post('/panel/user/update',[UserController::class, 'update']);
Route::post('/panel/user/delete',[UserController::class, 'delete']);
Route::post('/panel/user/avatar',[UserController::class, 'uploadAvatar']);
Route::post('/panel/user/avatar/delete',[UserController::class, 'removeAvatar']);

// Profil user yang sedang login (self-service)
Route::get('/panel/profile',              [ProfileController::class, 'index']);
Route::post('/panel/profile/update',      [ProfileController::class, 'update']);
Route::post('/panel/profile/password',    [ProfileController::class, 'password']);
Route::post('/panel/profile/avatar',      [ProfileController::class, 'uploadAvatar']);
Route::post('/panel/profile/avatar/delete',[ProfileController::class, 'removeAvatar']);

// Role CRUD
Route::get('/panel/role',  [RoleController::class, 'index']);
Route::get('/panel/role/index',  [RoleController::class, 'index']);
Route::get('/panel/role/data',   [RoleController::class, 'data']);
Route::get('/panel/role/create', [RoleController::class, 'create']);
Route::post('/panel/role/store', [RoleController::class, 'store']);
Route::get('/panel/role/edit',   [RoleController::class, 'edit']);
Route::post('/panel/role/update',[RoleController::class, 'update']);
Route::post('/panel/role/delete',[RoleController::class, 'delete']);

// Privilege CRUD
Route::get('/panel/privilege',   [PrivilegeController::class, 'index']);
Route::get('/panel/privilege/index',   [PrivilegeController::class, 'index']);
Route::get('/panel/privilege/data',    [PrivilegeController::class, 'data']);
Route::get('/panel/privilege/features', [PrivilegeController::class, 'features']);
Route::get('/panel/privilege/create',  [PrivilegeController::class, 'create']);
Route::post('/panel/privilege/store',  [PrivilegeController::class, 'store']);
Route::get('/panel/privilege/edit',    [PrivilegeController::class, 'edit']);
Route::post('/panel/privilege/update', [PrivilegeController::class, 'update']);
Route::post('/panel/privilege/delete', [PrivilegeController::class, 'delete']);

// Setting
Route::get('/panel/setting',  [SettingController::class, 'index']);
Route::get('/panel/setting/index',  [SettingController::class, 'index']);
Route::get('/panel/setting/data',   [SettingController::class, 'data']);
Route::post('/panel/setting/save',  [SettingController::class, 'save']);

// Panel Menu CRUD
Route::get( '/panel/panelmenu',         [PanelmenuController::class, 'index']);
Route::get( '/panel/panelmenu/index',   [PanelmenuController::class, 'index']);
Route::post('/panel/panelmenu/store',   [PanelmenuController::class, 'store']);
Route::get( '/panel/panelmenu/edit',    [PanelmenuController::class, 'edit']);
Route::post('/panel/panelmenu/update',  [PanelmenuController::class, 'update']);
Route::post('/panel/panelmenu/delete',  [PanelmenuController::class, 'delete']);
Route::post('/panel/panelmenu/reorder', [PanelmenuController::class, 'reorder']);

// Redis Management
Route::get('/panel/redis',   [RedisController::class, 'index']);
Route::get('/panel/redis/index',   [RedisController::class, 'index']);
Route::get('/panel/redis/keys',    [RedisController::class, 'keys']);
Route::get('/panel/redis/get',     [RedisController::class, 'getKey']);
Route::post('/panel/redis/set',    [RedisController::class, 'setKey']);
Route::post('/panel/redis/delete', [RedisController::class, 'deleteKey']);
Route::post('/panel/redis/rename', [RedisController::class, 'renameKey']);
Route::post('/panel/redis/flush',  [RedisController::class, 'flush']);

// Dynamic Entry CRUD (driven by YAML schema)
Route::get( '/panel/entry/{slug}',          [EntryController::class, 'index']);
Route::get( '/panel/entry/{slug}/data',     [EntryController::class, 'data']);
Route::get( '/panel/entry/{slug}/create',   [EntryController::class, 'create']);
Route::post('/panel/entry/{slug}/store',    [EntryController::class, 'store']);
Route::get( '/panel/entry/{slug}/edit',     [EntryController::class, 'edit']);
Route::post('/panel/entry/{slug}/update',   [EntryController::class, 'update']);
Route::post('/panel/entry/{slug}/delete',   [EntryController::class, 'delete']);
// Dynamic Entry CRUD — upload media
Route::post('/panel/entry/{slug}/upload',   [EntryController::class, 'upload']);

// Headless CMS — schema builder
Route::get( '/panel/cms',                   [CmsCollectionController::class, 'index']);
Route::get( '/panel/cms/index',             [CmsCollectionController::class, 'index']);
Route::get( '/panel/cms/data',              [CmsCollectionController::class, 'data']);
Route::get( '/panel/cms/create',            [CmsCollectionController::class, 'create']);
Route::post('/panel/cms/store',             [CmsCollectionController::class, 'store']);
Route::get( '/panel/cms/edit',              [CmsCollectionController::class, 'edit']);
Route::post('/panel/cms/update',            [CmsCollectionController::class, 'update']);
Route::post('/panel/cms/delete',            [CmsCollectionController::class, 'delete']);
Route::post('/panel/cms/sync',              [CmsCollectionController::class, 'sync']);
Route::get( '/panel/cms/export',            [CmsCollectionController::class, 'export']);
Route::post('/panel/cms/import',            [CmsCollectionController::class, 'import']);
Route::get( '/panel/cms/apidoc',            [CmsCollectionController::class, 'apidoc']);

// Headless CMS — per-client API keys
Route::get( '/panel/cms/apikey',            [CmsApiKeyController::class, 'index']);
Route::get( '/panel/cms/apikey/data',       [CmsApiKeyController::class, 'data']);
Route::post('/panel/cms/apikey/store',      [CmsApiKeyController::class, 'store']);
Route::post('/panel/cms/apikey/update',     [CmsApiKeyController::class, 'update']);
Route::post('/panel/cms/apikey/regenerate', [CmsApiKeyController::class, 'regenerate']);
Route::post('/panel/cms/apikey/delete',     [CmsApiKeyController::class, 'delete']);

// Headless CMS — generated REST API
$cmsApiPrefix = rtrim((string) config('plugin.yllumi.sayagi.app.cms.api_prefix', '/api/v1'), '/');
if ($cmsApiPrefix === '') {
    $cmsApiPrefix = '/api/v1';
}

Route::group($cmsApiPrefix, function () {
    Route::get(   '/openapi.json',   [CmsApiController::class, 'openapi']);
    Route::post(  '/uploads',        [CmsApiController::class, 'upload']);
    Route::get(   '/{slug}',         [CmsApiController::class, 'index']);
    Route::post(  '/{slug}',         [CmsApiController::class, 'store']);
    Route::get(   '/{slug}/{id}',    [CmsApiController::class, 'show']);
    Route::put(   '/{slug}/{id}',    [CmsApiController::class, 'update']);
    Route::patch( '/{slug}/{id}',    [CmsApiController::class, 'update']);
    Route::delete('/{slug}/{id}',    [CmsApiController::class, 'destroy']);
})->middleware([CmsApiMiddleware::class]);

Route::options($cmsApiPrefix, [CmsApiController::class, 'preflight']);
Route::options($cmsApiPrefix . '/{path:.+}', [CmsApiController::class, 'preflight']);
