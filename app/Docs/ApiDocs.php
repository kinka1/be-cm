<?php

namespace App\Docs;

use OpenApi\Attributes as OA;

#[OA\Info(title: 'Calon Mantu API', version: 'v1', description: 'API documentation for Calon Mantu')]
#[OA\Server(url: '/', description: 'Default Server')]
#[OA\SecurityScheme(securityScheme: 'BearerAuth', type: 'http', scheme: 'bearer', bearerFormat: 'JWT')]
class ApiDocs
{
    #[OA\Get(
        path: '/api/health',
        summary: 'Health check',
        tags: ['System'],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function health(): void
    {
    }

    #[OA\Post(
        path: '/api/auth/register',
        summary: 'Register user',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'username', 'password', 'password_confirmation', 'full_name', 'join_date', 'role_id'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'username', type: 'string'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                    new OA\Property(property: 'full_name', type: 'string'),
                    new OA\Property(property: 'store_id', type: 'integer'),
                    new OA\Property(property: 'join_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'role_id', type: 'integer'),
                ],
                type: 'object'
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function register(): void
    {
    }

    #[OA\Post(
        path: '/api/auth/login',
        summary: 'Login with username',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['username', 'password'],
                properties: [
                    new OA\Property(property: 'username', type: 'string'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                ],
                type: 'object'
            )
        ),
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function login(): void
    {
    }

    #[OA\Get(path: '/api/me', summary: 'Get current user', security: [['BearerAuth' => []]], tags: ['Auth'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function me(): void
    {
    }

    #[OA\Get(path: '/api/me/stores', summary: 'List stores accessible by current user', security: [['BearerAuth' => []]], tags: ['Auth'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function myStores(): void
    {
    }

    #[OA\Post(path: '/api/me/current-store', summary: 'Set current active store', security: [['BearerAuth' => []]], tags: ['Auth'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id'], properties: [new OA\Property(property: 'store_id', type: 'integer')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 403, description: 'Forbidden')])]
    public function updateMyCurrentStore(): void
    {
    }

    #[OA\Post(path: '/api/auth/logout', summary: 'Logout', security: [['BearerAuth' => []]], tags: ['Auth'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function logout(): void
    {
    }

    #[OA\Get(path: '/api/roles', summary: 'List roles', tags: ['Roles'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listRoles(): void
    {
    }

    #[OA\Post(
        path: '/api/roles',
        summary: 'Create role',
        tags: ['Roles'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['role_name'], properties: [new OA\Property(property: 'role_name', type: 'string')], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function createRole(): void
    {
    }

    #[OA\Get(path: '/api/roles/{id}', summary: 'Get role', tags: ['Roles'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showRole(): void
    {
    }

    #[OA\Put(path: '/api/roles/{id}', summary: 'Update role', tags: ['Roles'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['role_name'], properties: [new OA\Property(property: 'role_name', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateRole(): void
    {
    }

    #[OA\Delete(path: '/api/roles/{id}', summary: 'Delete role', tags: ['Roles'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteRole(): void
    {
    }

    #[OA\Get(path: '/api/stores', summary: 'List stores', tags: ['Stores'], parameters: [new OA\Parameter(name: 'is_active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listStores(): void
    {
    }

    #[OA\Post(path: '/api/stores', summary: 'Create store', tags: ['Stores'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_name', 'code'], properties: [new OA\Property(property: 'store_name', type: 'string'), new OA\Property(property: 'code', type: 'string'), new OA\Property(property: 'address', type: 'string'), new OA\Property(property: 'phone', type: 'string'), new OA\Property(property: 'is_active', type: 'boolean')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createStore(): void
    {
    }

    #[OA\Get(path: '/api/stores/{id}', summary: 'Get store', tags: ['Stores'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showStore(): void
    {
    }

    #[OA\Put(path: '/api/stores/{id}', summary: 'Update store', tags: ['Stores'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [new OA\Property(property: 'store_name', type: 'string'), new OA\Property(property: 'code', type: 'string'), new OA\Property(property: 'address', type: 'string'), new OA\Property(property: 'phone', type: 'string'), new OA\Property(property: 'is_active', type: 'boolean')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateStore(): void
    {
    }

    #[OA\Delete(path: '/api/stores/{id}', summary: 'Delete store', tags: ['Stores'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 422, description: 'Store has products or orders')])]
    public function deleteStore(): void
    {
    }

    #[OA\Get(path: '/api/employees', summary: 'List employees', description: 'Paginated employee list. Each employee item includes username and current_store_name from the linked user account when available. store_id filters employees assigned to that store via employee_store.', tags: ['Employees'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, description: 'Filter employees assigned to this store.', schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'role_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'OK. Response data is paginated and data.data[] contains username and current_store_name.' )])]
    public function listEmployees(): void
    {
    }

    #[OA\Post(
        path: '/api/employees',
        summary: 'Create employee or update existing employee for admin',
        description: 'If authenticated user role is admin and the submitted email or username already belongs to an employee, this endpoint updates that employee instead of failing with duplicate validation. Password, ktp, and kk are required only when creating a new employee.',
        tags: ['Employees'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['full_name', 'store_id', 'email', 'join_date', 'role_id', 'username'],
                    properties: [
                        new OA\Property(property: 'full_name', type: 'string'),
                        new OA\Property(property: 'store_id', type: 'integer'),
                        new OA\Property(property: 'email', type: 'string', format: 'email'),
                        new OA\Property(property: 'join_date', type: 'string', format: 'date'),
                        new OA\Property(property: 'role_id', type: 'integer'),
                        new OA\Property(property: 'username', type: 'string'),
                        new OA\Property(property: 'password', type: 'string', format: 'password'),
                        new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                        new OA\Property(property: 'ktp', type: 'string', format: 'binary'),
                        new OA\Property(property: 'kk', type: 'string', format: 'binary'),
                        new OA\Property(property: 'status', type: 'string', enum: ['active', 'inactive']),
                    ],
                    type: 'object'
                )
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Created'), new OA\Response(response: 200, description: 'Updated')]
    )]
    public function createEmployee(): void
    {
    }

    #[OA\Get(path: '/api/employees/{id}', summary: 'Get employee', tags: ['Employees'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showEmployee(): void
    {
    }

    #[OA\Put(path: '/api/employees/{id}', summary: 'Update employee', tags: ['Employees'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateEmployee(): void
    {
    }

    #[OA\Delete(path: '/api/employees/{id}', summary: 'Delete employee', tags: ['Employees'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteEmployee(): void
    {
    }

    #[OA\Get(path: '/api/employees/{employee}/stores', summary: 'List employee store access', description: 'Admin/SPV only. Returns stores assigned to an employee and the user current active store.', security: [['BearerAuth' => []]], tags: ['Employees'], parameters: [new OA\Parameter(name: 'employee', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 403, description: 'Admin/SPV only')])]
    public function listEmployeeStores(): void
    {
    }

    #[OA\Put(path: '/api/employees/{employee}/stores', summary: 'Sync employee store access', description: 'Admin/SPV only. Replaces all store access for the employee. current_store_id must be included in store_ids when sent.', security: [['BearerAuth' => []]], tags: ['Employees'], parameters: [new OA\Parameter(name: 'employee', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_ids'], properties: [new OA\Property(property: 'store_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [1, 3]), new OA\Property(property: 'current_store_id', type: 'integer', nullable: true, example: 3)], type: 'object')), responses: [new OA\Response(response: 200, description: 'Updated'), new OA\Response(response: 403, description: 'Admin/SPV only'), new OA\Response(response: 422, description: 'Validation error')])]
    public function syncEmployeeStores(): void
    {
    }

    #[OA\Post(path: '/api/employees/{employee}/stores/{store}', summary: 'Assign one store to employee', description: 'Admin/SPV only. Adds one store access without removing existing stores.', security: [['BearerAuth' => []]], tags: ['Employees'], parameters: [new OA\Parameter(name: 'employee', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'store', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'Updated'), new OA\Response(response: 403, description: 'Admin/SPV only'), new OA\Response(response: 404, description: 'Not found')])]
    public function assignEmployeeStore(): void
    {
    }

    #[OA\Delete(path: '/api/employees/{employee}/stores/{store}', summary: 'Remove one store from employee', description: 'Admin/SPV only. Removes one store access. If removed store is the employee current store, current_store_id is moved to the first remaining store or null.', security: [['BearerAuth' => []]], tags: ['Employees'], parameters: [new OA\Parameter(name: 'employee', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'store', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'Updated'), new OA\Response(response: 403, description: 'Admin/SPV only'), new OA\Response(response: 404, description: 'Not found')])]
    public function removeEmployeeStore(): void
    {
    }

    #[OA\Get(path: '/api/attendances', summary: 'List attendances', security: [['BearerAuth' => []]], tags: ['Attendances'], parameters: [new OA\Parameter(name: 'employee_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['hadir', 'izin', 'sakit', 'alpha'])), new OA\Parameter(name: 'from_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'to_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listAttendances(): void
    {
    }

    #[OA\Get(path: '/api/attendances/summary', summary: 'Get attendance summary', security: [['BearerAuth' => []]], tags: ['Attendances'], parameters: [new OA\Parameter(name: 'employee_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'from_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'to_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function attendanceSummary(): void
    {
    }

    #[OA\Get(path: '/api/attendances/today', summary: 'Get today attendance', security: [['BearerAuth' => []]], tags: ['Attendances'], parameters: [new OA\Parameter(name: 'employee_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 422, description: 'Employee required')])]
    public function todayAttendance(): void
    {
    }

    #[OA\Post(path: '/api/attendances/clock-in', summary: 'Clock in attendance', security: [['BearerAuth' => []]], tags: ['Attendances'], requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(properties: [new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'photo', type: 'string', format: 'binary'), new OA\Property(property: 'location_coordinates', type: 'string'), new OA\Property(property: 'notes', type: 'string')], type: 'object'))), responses: [new OA\Response(response: 201, description: 'Clock in success'), new OA\Response(response: 422, description: 'Already clocked in')])]
    public function clockInAttendance(): void
    {
    }

    #[OA\Post(path: '/api/attendances/clock-out', summary: 'Clock out attendance', security: [['BearerAuth' => []]], tags: ['Attendances'], requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'location_coordinates', type: 'string'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'Clock out success'), new OA\Response(response: 422, description: 'Not clocked in or already clocked out')])]
    public function clockOutAttendance(): void
    {
    }

    #[OA\Post(path: '/api/attendances', summary: 'Create attendance manually', security: [['BearerAuth' => []]], tags: ['Attendances'], requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['employee_id', 'date', 'status'], properties: [new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'date', type: 'string', format: 'date'), new OA\Property(property: 'clock_in', type: 'string', example: '08:00:00'), new OA\Property(property: 'clock_out', type: 'string', example: '17:00:00'), new OA\Property(property: 'photo', type: 'string', format: 'binary'), new OA\Property(property: 'photo_url', type: 'string'), new OA\Property(property: 'status', type: 'string', enum: ['hadir', 'izin', 'sakit', 'alpha']), new OA\Property(property: 'location_coordinates', type: 'string'), new OA\Property(property: 'notes', type: 'string')], type: 'object'))), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createAttendance(): void
    {
    }

    #[OA\Get(path: '/api/attendances/{id}', summary: 'Get attendance', security: [['BearerAuth' => []]], tags: ['Attendances'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showAttendance(): void
    {
    }

    #[OA\Put(path: '/api/attendances/{id}', summary: 'Update attendance', security: [['BearerAuth' => []]], tags: ['Attendances'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['employee_id', 'date', 'status'], properties: [new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'date', type: 'string', format: 'date'), new OA\Property(property: 'clock_in', type: 'string', example: '08:00:00'), new OA\Property(property: 'clock_out', type: 'string', example: '17:00:00'), new OA\Property(property: 'photo', type: 'string', format: 'binary'), new OA\Property(property: 'photo_url', type: 'string'), new OA\Property(property: 'status', type: 'string', enum: ['hadir', 'izin', 'sakit', 'alpha']), new OA\Property(property: 'location_coordinates', type: 'string'), new OA\Property(property: 'notes', type: 'string')], type: 'object'))), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateAttendance(): void
    {
    }

    #[OA\Delete(path: '/api/attendances/{id}', summary: 'Delete attendance', security: [['BearerAuth' => []]], tags: ['Attendances'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteAttendance(): void
    {
    }

    #[OA\Get(path: '/api/categories', summary: 'List categories', description: 'Paginated category list.', tags: ['Categories'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 1)), new OA\Parameter(name: 'per_page', in: 'query', required: false, description: 'Items per page. Min 1, max 100, default 15.', schema: new OA\Schema(type: 'integer', example: 15))], responses: [new OA\Response(response: 200, description: 'OK. Data is a Laravel paginated response.'), new OA\Response(response: 422, description: 'Validation error')])]
    public function listCategories(): void
    {
    }

    #[OA\Post(path: '/api/categories', summary: 'Create category', tags: ['Categories'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'category_name'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'category_name', type: 'string'), new OA\Property(property: 'description', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createCategory(): void
    {
    }

    #[OA\Get(path: '/api/categories/{id}', summary: 'Get category', tags: ['Categories'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showCategory(): void
    {
    }

    #[OA\Put(path: '/api/categories/{id}', summary: 'Update category', tags: ['Categories'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'category_name'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'category_name', type: 'string'), new OA\Property(property: 'description', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateCategory(): void
    {
    }

    #[OA\Delete(path: '/api/categories/{id}', summary: 'Delete category', tags: ['Categories'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteCategory(): void
    {
    }

    #[OA\Get(path: '/api/products', summary: 'List products', tags: ['Products'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'is_active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listProducts(): void
    {
    }

    #[OA\Post(
        path: '/api/products',
        summary: 'Create product',
        tags: ['Products'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'product_name', 'sku', 'category_id', 'unit_of_measure'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'product_name', type: 'string'), new OA\Property(property: 'sku', type: 'string'), new OA\Property(property: 'category_id', type: 'integer'), new OA\Property(property: 'description', type: 'string'), new OA\Property(property: 'unit_of_measure', type: 'string'), new OA\Property(property: 'minimum_stock', type: 'number'), new OA\Property(property: 'current_stock', type: 'number'), new OA\Property(property: 'cost_price', type: 'number'), new OA\Property(property: 'selling_price', type: 'number'), new OA\Property(property: 'is_active', type: 'boolean')], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function createProduct(): void
    {
    }

    #[OA\Get(path: '/api/products/{id}', summary: 'Get product', tags: ['Products'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showProduct(): void
    {
    }

    #[OA\Put(path: '/api/products/{id}', summary: 'Update product', tags: ['Products'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateProduct(): void
    {
    }

    #[OA\Delete(path: '/api/products/{id}', summary: 'Delete product', tags: ['Products'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteProduct(): void
    {
    }

    #[OA\Get(
        path: '/api/products/{id}/recipes',
        summary: 'List recipes for a product',
        tags: ['Recipes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function productRecipes(): void
    {
    }

    #[OA\Get(
        path: '/api/recipes',
        summary: 'List recipes',
        tags: ['Recipes'],
        parameters: [
            new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'ingredient_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function listRecipes(): void
    {
    }

    #[OA\Post(
        path: '/api/recipes',
        summary: 'Create recipe',
        tags: ['Recipes'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'ingredient_id', 'quantity_needed', 'unit'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'ingredient_id', type: 'integer'), new OA\Property(property: 'quantity_needed', type: 'number'), new OA\Property(property: 'unit', type: 'string')], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function createRecipe(): void
    {
    }

    #[OA\Get(path: '/api/recipes/{id}', summary: 'Get recipe', tags: ['Recipes'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showRecipe(): void
    {
    }

    #[OA\Put(path: '/api/recipes/{id}', summary: 'Update recipe', tags: ['Recipes'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'ingredient_id', 'quantity_needed', 'unit'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'ingredient_id', type: 'integer'), new OA\Property(property: 'quantity_needed', type: 'number'), new OA\Property(property: 'unit', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateRecipe(): void
    {
    }

    #[OA\Delete(path: '/api/recipes/{id}', summary: 'Delete recipe', tags: ['Recipes'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteRecipe(): void
    {
    }

    #[OA\Get(path: '/api/stock-transactions', summary: 'List stock transactions', tags: ['Stock'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'employee_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'transaction_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'reference_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'from_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'to_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listStockTransactions(): void
    {
    }

    #[OA\Post(path: '/api/stock-transactions', summary: 'Create stock transaction', tags: ['Stock'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'transaction_type', 'quantity', 'reference_type'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'transaction_type', type: 'string', enum: ['in', 'out', 'adjustment']), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'reference_type', type: 'string', enum: ['purchase', 'sale', 'adjustment']), new OA\Property(property: 'reference_id', type: 'integer'), new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'notes', type: 'string'), new OA\Property(property: 'transaction_date', type: 'string', format: 'date-time')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createStockTransaction(): void
    {
    }

    #[OA\Get(path: '/api/stock-report', summary: 'Get stock report', tags: ['Stock'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'low_stock_only', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function stockReport(): void
    {
    }

    #[OA\Get(path: '/api/ingredient-stock', summary: 'Get warehouse ingredient stock', tags: ['Stock'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'low_stock_only', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')), new OA\Parameter(name: 'is_active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function ingredientStock(): void
    {
    }

    #[OA\Get(path: '/api/ingredients/import-template', summary: 'Download ingredient import CSV template', tags: ['Stock'], responses: [new OA\Response(response: 200, description: 'CSV file')])]
    public function ingredientImportTemplate(): void
    {
    }

    #[OA\Get(path: '/api/ingredients/import-template.xlsx', summary: 'Download ingredient import Excel template', tags: ['Stock'], responses: [new OA\Response(response: 200, description: 'XLSX file')])]
    public function ingredientImportExcelTemplate(): void
    {
    }

    #[OA\Post(path: '/api/ingredients/import', summary: 'Import warehouse ingredients from CSV or XLSX', tags: ['Stock'], requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['file'], properties: [new OA\Property(property: 'file', type: 'string', format: 'binary'), new OA\Property(property: 'store_id', type: 'integer', description: 'Optional store override. If empty, store_code column is used.'), new OA\Property(property: 'category_id', type: 'integer', description: 'Optional category override. If empty, category_name column is used or auto-created.')], type: 'object'))), responses: [new OA\Response(response: 200, description: 'Import completed'), new OA\Response(response: 422, description: 'Validation error')])]
    public function importIngredients(): void
    {
    }

    #[OA\Get(path: '/api/menus/import-template', summary: 'Download menu import CSV template', tags: ['Stock'], responses: [new OA\Response(response: 200, description: 'CSV file')])]
    public function menuImportTemplate(): void
    {
    }

    #[OA\Get(path: '/api/menus/import-template.xlsx', summary: 'Download menu import Excel template', tags: ['Stock'], responses: [new OA\Response(response: 200, description: 'XLSX file')])]
    public function menuImportExcelTemplate(): void
    {
    }

    #[OA\Post(path: '/api/menus/import', summary: 'Import menu products from CSV or XLSX', tags: ['Stock'], requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['file'], properties: [new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'CSV, TXT, or XLSX file. Max 5MB. Required columns: store_code, category_name, product_name, sku, unit_of_measure, minimum_stock, current_stock, cost_price, selling_price, description, is_active.'), new OA\Property(property: 'store_id', type: 'integer', description: 'Optional store override. If filled, store_code column is ignored.'), new OA\Property(property: 'category_id', type: 'integer', description: 'Optional category override. If filled, category_name column is ignored.')], type: 'object'))), responses: [new OA\Response(response: 200, description: 'Import completed. Response data contains created, updated, skipped, and errors.'), new OA\Response(response: 422, description: 'Validation error')])]
    public function importMenus(): void
    {
    }

    #[OA\Get(
        path: '/api/tables',
        summary: 'List QR tables',
        tags: ['Tables'],
        parameters: [
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['available', 'occupied', 'reserved'])),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function listTables(): void
    {
    }

    #[OA\Post(
        path: '/api/tables',
        summary: 'Create QR table',
        tags: ['Tables'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'table_number', 'capacity'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'table_number', type: 'string'), new OA\Property(property: 'qr_code', type: 'string'), new OA\Property(property: 'capacity', type: 'integer'), new OA\Property(property: 'status', type: 'string', enum: ['available', 'occupied', 'reserved'])], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function createTable(): void
    {
    }

    #[OA\Get(path: '/api/tables/{id}', summary: 'Get QR table', tags: ['Tables'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showTable(): void
    {
    }

    #[OA\Put(path: '/api/tables/{id}', summary: 'Update QR table', tags: ['Tables'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'table_number', 'qr_code', 'capacity', 'status'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'table_number', type: 'string'), new OA\Property(property: 'qr_code', type: 'string'), new OA\Property(property: 'capacity', type: 'integer'), new OA\Property(property: 'status', type: 'string', enum: ['available', 'occupied', 'reserved'])], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateTable(): void
    {
    }

    #[OA\Delete(path: '/api/tables/{id}', summary: 'Delete QR table', tags: ['Tables'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteTable(): void
    {
    }

    #[OA\Patch(path: '/api/tables/{id}/status', summary: 'Update QR table status', tags: ['Tables'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['status'], properties: [new OA\Property(property: 'status', type: 'string', enum: ['available', 'occupied', 'reserved'])], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateTableStatus(): void
    {
    }

    #[OA\Get(
        path: '/api/pos/menu',
        summary: 'List active POS menu',
        tags: ['POS'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function listPosMenu(): void
    {
    }

    #[OA\Get(
        path: '/api/pos/menu/version',
        summary: 'Menu version for a store, to tell whether the POS menu changed',
        tags: ['POS'],
        parameters: [
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(response: 403, description: 'Store not accessible'),
        ]
    )]
    public function posMenuVersion(): void
    {
    }

    #[OA\Get(
        path: '/api/public/pos/menu',
        summary: 'Public list active POS menu without authentication',
        tags: ['Public'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function publicListPosMenu(): void
    {
    }

    #[OA\Get(
        path: '/api/public/pos/orders/{order_number}/payment-status',
        summary: 'Public QR order payment status without authentication',
        tags: ['Public'],
        parameters: [
            new OA\Parameter(name: 'order_number', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'ORD-20260813151418-4907')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK'),
            new OA\Response(response: 404, description: 'Order not found'),
        ]
    )]
    public function publicOrderPaymentStatus(): void
    {
    }

    #[OA\Get(
        path: '/api/pos/tables/{qr_code}/menu',
        summary: 'List active POS menu for QR table',
        tags: ['POS'],
        parameters: [
            new OA\Parameter(name: 'qr_code', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function listPosTableMenu(): void
    {
    }

    #[OA\Post(
        path: '/api/pos/qr-orders',
        summary: 'Create QR order and Midtrans QRIS payment',
        tags: ['POS'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['qr_code', 'items'], properties: [new OA\Property(property: 'qr_code', type: 'string'), new OA\Property(property: 'customer_name', type: 'string'), new OA\Property(property: 'customer_email', type: 'string', format: 'email', description: 'Optional customer email for sending payment receipt after successful Xendit payment'), new OA\Property(property: 'discount', type: 'number'), new OA\Property(property: 'items', type: 'array', items: new OA\Items(properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object'))], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function createQrOrder(): void
    {
    }

    #[OA\Post(
        path: '/api/pos/cashier-sessions/open',
        summary: 'Open cashier session',
        security: [['BearerAuth' => []]],
        tags: ['POS Cashier Sessions'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'opening_cash'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'opening_cash', type: 'number'), new OA\Property(property: 'opening_notes', type: 'string')], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Opened'), new OA\Response(response: 422, description: 'Already open or invalid')]
    )]
    public function openCashierSession(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions/current', summary: 'Get current open cashier session', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function currentCashierSession(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions', summary: 'List cashier sessions', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'employee_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'closed'])), new OA\Parameter(name: 'from_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'to_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listCashierSessions(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions/{id}', summary: 'Get cashier session detail', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showCashierSession(): void
    {
    }

    #[OA\Post(path: '/api/pos/cashier-sessions/{id}/cash-movements', summary: 'Create cashier cash movement', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['type', 'amount'], properties: [new OA\Property(property: 'type', type: 'string', enum: ['cash_in', 'cash_out']), new OA\Property(property: 'amount', type: 'number'), new OA\Property(property: 'category', type: 'string'), new OA\Property(property: 'description', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created'), new OA\Response(response: 422, description: 'Session closed')])]
    public function createCashierCashMovement(): void
    {
    }

    #[OA\Post(path: '/api/pos/cashier-sessions/{id}/close', summary: 'Close cashier session', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['closing_cash'], properties: [new OA\Property(property: 'closing_cash', type: 'number'), new OA\Property(property: 'closing_notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'Closed'), new OA\Response(response: 422, description: 'Already closed')])]
    public function closeCashierSession(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions/{id}/summary', summary: 'Get cashier session summary', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function cashierSessionSummary(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions/{id}/print-summary', summary: 'Get fresh cashier session print summary', description: 'Returns fresh session metadata, sales summary, paid orders, and cash movements for the selected session.', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 403, description: 'Unauthorized store access')])]
    public function cashierSessionPrintSummary(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions/{id}/orders', summary: 'List cashier session orders', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function cashierSessionOrders(): void
    {
    }

    #[OA\Get(path: '/api/pos/cashier-sessions/{id}/cash-movements', summary: 'List cashier session cash movements', security: [['BearerAuth' => []]], tags: ['POS Cashier Sessions'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function cashierSessionCashMovements(): void
    {
    }

    #[OA\Get(path: '/api/pos/payment-methods', summary: 'List manual POS payment methods', security: [['BearerAuth' => []]], tags: ['POS'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listPosPaymentMethods(): void
    {
    }

    #[OA\Get(path: '/api/pos/modifiers', summary: 'List POS modifiers', security: [['BearerAuth' => []]], tags: ['POS Modifiers'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'is_active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listPosModifiers(): void
    {
    }

    #[OA\Post(path: '/api/pos/modifiers', summary: 'Create POS modifier', security: [['BearerAuth' => []]], tags: ['POS Modifiers'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'name', 'price_delta'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'name', type: 'string', example: 'Upsize'), new OA\Property(property: 'price_delta', type: 'number', example: 3000), new OA\Property(property: 'is_active', type: 'boolean')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created'), new OA\Response(response: 422, description: 'Validation error')])]
    public function createPosModifier(): void
    {
    }

    #[OA\Patch(path: '/api/pos/modifiers/{modifier}', summary: 'Update POS modifier', security: [['BearerAuth' => []]], tags: ['POS Modifiers'], parameters: [new OA\Parameter(name: 'modifier', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [new OA\Property(property: 'name', type: 'string', example: 'Upsize Large'), new OA\Property(property: 'price_delta', type: 'number', example: 3000), new OA\Property(property: 'is_active', type: 'boolean')], type: 'object')), responses: [new OA\Response(response: 200, description: 'Updated'), new OA\Response(response: 404, description: 'Not found'), new OA\Response(response: 422, description: 'Validation error')])]
    public function updatePosModifier(): void
    {
    }

    #[OA\Delete(path: '/api/pos/modifiers/{modifier}', summary: 'Delete POS modifier', security: [['BearerAuth' => []]], tags: ['POS Modifiers'], parameters: [new OA\Parameter(name: 'modifier', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'Deleted'), new OA\Response(response: 404, description: 'Not found')])]
    public function deletePosModifier(): void
    {
    }

    #[OA\Post(path: '/api/pos/categories/{category}/modifiers', summary: 'Assign POS modifier to category', security: [['BearerAuth' => []]], tags: ['POS Modifiers'], parameters: [new OA\Parameter(name: 'category', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['modifier_id'], properties: [new OA\Property(property: 'modifier_id', type: 'integer'), new OA\Property(property: 'is_active', type: 'boolean')], type: 'object')), responses: [new OA\Response(response: 200, description: 'Updated'), new OA\Response(response: 422, description: 'Validation error')])]
    public function assignPosModifierToCategory(): void
    {
    }

    #[OA\Get(path: '/api/pos/carts', summary: 'List named POS carts', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'checked_out', 'cancelled']))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listNamedPosCarts(): void
    {
    }

    #[OA\Post(path: '/api/pos/carts', summary: 'Create named POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'name'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'name', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createNamedPosCart(): void
    {
    }

    #[OA\Get(path: '/api/pos/carts/{cart}', summary: 'Get named POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showNamedPosCart(): void
    {
    }

    #[OA\Patch(path: '/api/pos/carts/{cart}', summary: 'Rename named POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['name'], properties: [new OA\Property(property: 'name', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateNamedPosCart(): void
    {
    }

    #[OA\Delete(path: '/api/pos/carts/{cart}', summary: 'Delete named POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteNamedPosCart(): void
    {
    }

    #[OA\Post(path: '/api/pos/carts/{cart}/items', summary: 'Add item to named POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'quantity'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function addNamedPosCartItem(): void
    {
    }

    #[OA\Post(path: '/api/pos/carts/{cart}/items/bulk', summary: 'Add multiple items to named POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['items'], properties: [new OA\Property(property: 'items', type: 'array', minItems: 1, items: new OA\Items(required: ['product_id', 'quantity'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string', nullable: true)], type: 'object'))], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created'), new OA\Response(response: 422, description: 'Validation error')])]
    public function addBulkNamedPosCartItems(): void
    {
    }

    #[OA\Put(path: '/api/pos/carts/{cart}/items', summary: 'Replace/sync named POS cart items', description: 'Supports menu items and custom manual cashier items. For custom items use type=custom, custom_name, unit_price, and no modifiers.', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['items'], properties: [new OA\Property(property: 'items', type: 'array', items: new OA\Items(required: ['quantity'], properties: [new OA\Property(property: 'type', type: 'string', enum: ['menu', 'custom'], example: 'menu'), new OA\Property(property: 'product_id', type: 'integer', nullable: true, description: 'Required for menu items'), new OA\Property(property: 'custom_name', type: 'string', nullable: true, description: 'Required for custom items'), new OA\Property(property: 'unit_price', type: 'number', nullable: true, description: 'Required for custom items'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string', nullable: true), new OA\Property(property: 'modifiers', type: 'array', maxItems: 1, items: new OA\Items(required: ['modifier_id'], properties: [new OA\Property(property: 'modifier_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'integer', maximum: 1, example: 1)], type: 'object'))], type: 'object'))], type: 'object')), responses: [new OA\Response(response: 200, description: 'Updated with final cart state'), new OA\Response(response: 422, description: 'Validation error')])]
    public function replaceNamedPosCartItems(): void
    {
    }

    #[OA\Patch(path: '/api/pos/carts/{cart}/items/{item}', summary: 'Update named POS cart item', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'item', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['quantity'], properties: [new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateNamedPosCartItem(): void
    {
    }

    #[OA\Delete(path: '/api/pos/carts/{cart}/items/{item}', summary: 'Remove named POS cart item', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'item', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function removeNamedPosCartItem(): void
    {
    }

    #[OA\Delete(path: '/api/pos/carts/{cart}/items', summary: 'Clear named POS cart items', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function clearNamedPosCartItems(): void
    {
    }

    #[OA\Post(path: '/api/pos/carts/{cart}/checkout', summary: 'Checkout named POS cart', description: 'idempotency_key is required. Retry with the same key and same payload returns the same order. Same key with different payload returns 422.', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'cart', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['order_type', 'payment_method', 'idempotency_key'], properties: [new OA\Property(property: 'order_type', type: 'string', enum: ['dine_in_cashier', 'takeaway']), new OA\Property(property: 'table_id', type: 'integer', description: 'Optional legacy table relation to calon_mantu.id'), new OA\Property(property: 'table_label', type: 'string', description: 'Free text table label without database relation, e.g. Meja 01'), new OA\Property(property: 'customer_name', type: 'string'), new OA\Property(property: 'payment_method', type: 'string', enum: ['cash', 'qris', 'transfer']), new OA\Property(property: 'amount_paid', type: 'number'), new OA\Property(property: 'discount', type: 'number'), new OA\Property(property: 'idempotency_key', type: 'string', example: '0b7d9b6e-78da-4e7c-99f3-d93244ed4f61')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Checked out'), new OA\Response(response: 200, description: 'Same idempotency key returned existing order'), new OA\Response(response: 409, description: 'Checkout is still processing'), new OA\Response(response: 422, description: 'Empty cart, different payload, or validation error')])]
    public function checkoutNamedPosCart(): void
    {
    }

    #[OA\Get(path: '/api/pos/cart', summary: 'Get current POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showPosCart(): void
    {
    }

    #[OA\Post(path: '/api/pos/cart/items', summary: 'Add item to POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'product_id', 'quantity'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function addPosCartItem(): void
    {
    }

    #[OA\Patch(path: '/api/pos/cart/items/{id}', summary: 'Update POS cart item', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['quantity'], properties: [new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updatePosCartItem(): void
    {
    }

    #[OA\Delete(path: '/api/pos/cart/items/{id}', summary: 'Remove POS cart item', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function removePosCartItem(): void
    {
    }

    #[OA\Delete(path: '/api/pos/cart', summary: 'Clear POS cart', security: [['BearerAuth' => []]], tags: ['POS Cart'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function clearPosCart(): void
    {
    }

    #[OA\Post(path: '/api/pos/cart/checkout', summary: 'Checkout POS cart into cashier order', description: 'idempotency_key is required. Retry with the same key and same payload returns the same order. Same key with different payload returns 422.', security: [['BearerAuth' => []]], tags: ['POS Cart'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'order_type', 'payment_method', 'idempotency_key'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'order_type', type: 'string', enum: ['dine_in_cashier', 'takeaway']), new OA\Property(property: 'table_id', type: 'integer', description: 'Optional legacy table relation to calon_mantu.id'), new OA\Property(property: 'table_label', type: 'string', description: 'Free text table label without database relation, e.g. Meja 01'), new OA\Property(property: 'customer_name', type: 'string'), new OA\Property(property: 'payment_method', type: 'string', enum: ['cash', 'qris', 'transfer']), new OA\Property(property: 'amount_paid', type: 'number'), new OA\Property(property: 'discount', type: 'number'), new OA\Property(property: 'idempotency_key', type: 'string', example: '0b7d9b6e-78da-4e7c-99f3-d93244ed4f61')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Checked out'), new OA\Response(response: 200, description: 'Same idempotency key returned existing order'), new OA\Response(response: 409, description: 'Checkout is still processing'), new OA\Response(response: 422, description: 'Empty cart, different payload, or validation error')])]
    public function checkoutPosCart(): void
    {
    }

    #[OA\Post(
        path: '/api/pos/cashier-orders',
        summary: 'Create cashier order with manual payment',
        security: [['BearerAuth' => []]],
        tags: ['POS'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['order_type', 'store_id', 'employee_id', 'payment_method', 'items'], properties: [new OA\Property(property: 'order_type', type: 'string', enum: ['dine_in_cashier', 'takeaway']), new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'table_id', type: 'integer', description: 'Optional legacy table relation to calon_mantu.id'), new OA\Property(property: 'table_label', type: 'string', description: 'Free text table label without database relation, e.g. Meja 01'), new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'customer_name', type: 'string'), new OA\Property(property: 'payment_method', type: 'string', enum: ['cash', 'qris', 'transfer']), new OA\Property(property: 'amount_paid', type: 'number', description: 'Required for cash. Ignored for qris/transfer; backend records total_amount.'), new OA\Property(property: 'discount', type: 'number'), new OA\Property(property: 'items', type: 'array', items: new OA\Items(properties: [new OA\Property(property: 'type', type: 'string', enum: ['menu', 'custom']), new OA\Property(property: 'product_id', type: 'integer', nullable: true), new OA\Property(property: 'custom_name', type: 'string', nullable: true), new OA\Property(property: 'unit_price', type: 'number', nullable: true), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object'))], type: 'object')),
        responses: [new OA\Response(response: 201, description: 'Created')]
    )]
    public function createCashierOrder(): void
    {
    }

    #[OA\Post(
        path: '/api/pos/sync',
        summary: 'Sync offline POS entries (session open, order, cash movement, session close)',
        description: 'Processes up to 20 entries in order, one DB transaction per entry. local_id (UUID) is the idempotency key: resending the same entry returns the stored result with duplicate=true; the same local_id with a different payload is rejected (local_id_reused). A valid request always returns 200 with one result per entry (status ok|rejected|retry). Payload shapes and result codes: POS_OFFLINE_SYNC_API.md.',
        security: [['BearerAuth' => []]],
        tags: ['POS'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'entries'], properties: [new OA\Property(property: 'store_id', type: 'integer', example: 1), new OA\Property(property: 'entries', type: 'array', maxItems: 20, items: new OA\Items(required: ['local_id', 'type', 'payload'], properties: [new OA\Property(property: 'local_id', type: 'string', format: 'uuid', example: '3f8b1c2e-6a1d-4f5e-9b7a-1c2d3e4f5a6b'), new OA\Property(property: 'type', type: 'string', enum: ['session_open', 'order', 'cash_movement', 'session_close']), new OA\Property(property: 'payload', type: 'object', description: 'Shape depends on type, see POS_OFFLINE_SYNC_API.md section 4.3')], type: 'object'))], type: 'object')),
        responses: [new OA\Response(response: 200, description: 'Per-entry results in request order: {local_id, status: ok|rejected|retry, server_id, order_number, price_mismatch, summary_mismatch, duplicate, code, message}'), new OA\Response(response: 403, description: 'store_id is not accessible for this user'), new OA\Response(response: 422, description: 'Invalid request shape (more than 20 entries, local_id not a UUID, unknown type) or user without employee')]
    )]
    public function syncPosEntries(): void
    {
    }

    #[OA\Get(path: '/api/pos/orders', summary: 'List POS orders without pagination (defaults to today)', security: [['BearerAuth' => []]], tags: ['POS'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'order_status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'payment_status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'date', in: 'query', required: false, description: 'Filter orders by order_date. Format: YYYY-MM-DD. Defaults to today (Asia/Jakarta) when both date and search are empty; use /api/pos/orders/paginated for full history.', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-08-13')), new OA\Parameter(name: 'search', in: 'query', required: false, description: 'Partial match on order_number or client_order_number (temporary number printed by an offline tablet). When set without date, all days are searched.', schema: new OA\Schema(type: 'string', example: 'T1-261011-0042'))], responses: [new OA\Response(response: 200, description: 'OK. Data is an array of all matching orders.'), new OA\Response(response: 422, description: 'Validation error')])]
    public function listPosOrders(): void
    {
    }

    #[OA\Get(path: '/api/pos/orders/paginated', summary: 'List POS orders with pagination', security: [['BearerAuth' => []]], tags: ['POS'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'order_status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'payment_status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'date', in: 'query', required: false, description: 'Filter orders by order_date. Format: YYYY-MM-DD.', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-08-13')), new OA\Parameter(name: 'search', in: 'query', required: false, description: 'Partial match on order_number or client_order_number (temporary number printed by an offline tablet).', schema: new OA\Schema(type: 'string', example: 'T1-261011-0042')), new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 1)), new OA\Parameter(name: 'per_page', in: 'query', required: false, description: 'Items per page. Min 1, max 100, default 15.', schema: new OA\Schema(type: 'integer', example: 15))], responses: [new OA\Response(response: 200, description: 'OK. Data is a Laravel paginated response.'), new OA\Response(response: 422, description: 'Validation error')])]
    public function listPaginatedPosOrders(): void
    {
    }

    #[OA\Get(path: '/api/pos/orders/{id}', summary: 'Get POS order', security: [['BearerAuth' => []]], tags: ['POS'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showPosOrder(): void
    {
    }

    #[OA\Patch(path: '/api/pos/orders/{id}/status', summary: 'Update POS order status', security: [['BearerAuth' => []]], tags: ['POS'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['order_status'], properties: [new OA\Property(property: 'order_status', type: 'string', enum: ['preparing', 'ready', 'completed', 'cancelled'])], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updatePosOrderStatus(): void
    {
    }

    #[OA\Patch(path: '/api/pos/orders/{id}/payment-status', summary: 'Manually update POS order payment status', security: [['BearerAuth' => []]], tags: ['POS'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['payment_status'], properties: [new OA\Property(property: 'payment_status', type: 'string', enum: ['pending', 'paid', 'cancelled'])], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 422, description: 'Completed order or paid payment cannot be reverted')])]
    public function updatePosOrderPaymentStatus(): void
    {
    }

    #[OA\Get(path: '/api/products/deleted', summary: 'List deleted products', tags: ['Products'], parameters: [new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deletedProducts(): void
    {
    }

    #[OA\Post(path: '/api/products/{id}/restore', summary: 'Restore deleted product', tags: ['Products'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function restoreProduct(): void
    {
    }

    #[OA\Delete(path: '/api/products/{id}/force', summary: 'Permanently delete product', tags: ['Products'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function forceDeleteProduct(): void
    {
    }

    #[OA\Get(path: '/api/stock-alerts', summary: 'List low stock products', tags: ['Asset Management'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function stockAlerts(): void
    {
    }

    #[OA\Get(path: '/api/stock-alerts/summary', summary: 'Get stock alert summary', tags: ['Asset Management'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function stockAlertSummary(): void
    {
    }

    #[OA\Get(path: '/api/products/{id}/stock-card', summary: 'Get product stock card', tags: ['Asset Management'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'from_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'to_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')), new OA\Parameter(name: 'transaction_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['in', 'out', 'adjustment'])), new OA\Parameter(name: 'reference_type', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function productStockCard(): void
    {
    }

    #[OA\Get(path: '/api/stock-report/export', summary: 'Export stock report CSV', tags: ['Stock'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'low_stock_only', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'CSV file')])]
    public function exportStockReport(): void
    {
    }

    #[OA\Get(path: '/api/suppliers', summary: 'List suppliers', tags: ['Suppliers'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'inactive'])), new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listSuppliers(): void
    {
    }

    #[OA\Post(path: '/api/suppliers', summary: 'Create supplier', tags: ['Suppliers'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'supplier_name'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'supplier_name', type: 'string'), new OA\Property(property: 'contact_name', type: 'string'), new OA\Property(property: 'phone', type: 'string'), new OA\Property(property: 'email', type: 'string', format: 'email'), new OA\Property(property: 'address', type: 'string'), new OA\Property(property: 'status', type: 'string', enum: ['active', 'inactive'])], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createSupplier(): void
    {
    }

    #[OA\Get(path: '/api/suppliers/{id}', summary: 'Get supplier', tags: ['Suppliers'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showSupplier(): void
    {
    }

    #[OA\Put(path: '/api/suppliers/{id}', summary: 'Update supplier', tags: ['Suppliers'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'supplier_name', 'status'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'supplier_name', type: 'string'), new OA\Property(property: 'contact_name', type: 'string'), new OA\Property(property: 'phone', type: 'string'), new OA\Property(property: 'email', type: 'string', format: 'email'), new OA\Property(property: 'address', type: 'string'), new OA\Property(property: 'status', type: 'string', enum: ['active', 'inactive'])], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updateSupplier(): void
    {
    }

    #[OA\Delete(path: '/api/suppliers/{id}', summary: 'Delete supplier', tags: ['Suppliers'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function deleteSupplier(): void
    {
    }

    #[OA\Get(path: '/api/purchase-orders', summary: 'List purchase orders', tags: ['Purchase Orders'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'ordered', 'received', 'cancelled'])), new OA\Parameter(name: 'supplier_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listPurchaseOrders(): void
    {
    }

    #[OA\Post(path: '/api/purchase-orders', summary: 'Create purchase order', tags: ['Purchase Orders'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'order_date', 'items'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'supplier_id', type: 'integer'), new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'order_date', type: 'string', format: 'date'), new OA\Property(property: 'notes', type: 'string'), new OA\Property(property: 'items', type: 'array', items: new OA\Items(required: ['product_id', 'quantity'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'unit_cost', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object'))], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createPurchaseOrder(): void
    {
    }

    #[OA\Get(path: '/api/purchase-orders/{id}', summary: 'Get purchase order', tags: ['Purchase Orders'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showPurchaseOrder(): void
    {
    }

    #[OA\Put(path: '/api/purchase-orders/{id}', summary: 'Update purchase order', tags: ['Purchase Orders'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'order_date', 'status'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'supplier_id', type: 'integer'), new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'order_date', type: 'string', format: 'date'), new OA\Property(property: 'status', type: 'string', enum: ['draft', 'ordered', 'cancelled']), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function updatePurchaseOrder(): void
    {
    }

    #[OA\Post(path: '/api/purchase-orders/{id}/receive', summary: 'Receive purchase order', tags: ['Purchase Orders'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function receivePurchaseOrder(): void
    {
    }

    #[OA\Post(path: '/api/purchase-orders/{id}/cancel', summary: 'Cancel purchase order', tags: ['Purchase Orders'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function cancelPurchaseOrder(): void
    {
    }

    #[OA\Get(path: '/api/stock-opnames', summary: 'List stock opnames', tags: ['Stock Opnames'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listStockOpnames(): void
    {
    }

    #[OA\Post(path: '/api/stock-opnames', summary: 'Create stock opname', tags: ['Stock Opnames'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['store_id', 'opname_date'], properties: [new OA\Property(property: 'store_id', type: 'integer'), new OA\Property(property: 'employee_id', type: 'integer'), new OA\Property(property: 'opname_date', type: 'string', format: 'date'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createStockOpname(): void
    {
    }

    #[OA\Get(path: '/api/stock-opnames/{id}', summary: 'Get stock opname', tags: ['Stock Opnames'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function showStockOpname(): void
    {
    }

    #[OA\Post(path: '/api/stock-opnames/{id}/items', summary: 'Add stock opname item', tags: ['Stock Opnames'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'physical_stock'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'physical_stock', type: 'number'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function addStockOpnameItem(): void
    {
    }

    #[OA\Post(path: '/api/stock-opnames/{id}/submit', summary: 'Submit stock opname', tags: ['Stock Opnames'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function submitStockOpname(): void
    {
    }

    #[OA\Post(path: '/api/stock-opnames/{id}/approve', summary: 'Approve stock opname', tags: ['Stock Opnames'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [new OA\Property(property: 'approved_by', type: 'integer')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function approveStockOpname(): void
    {
    }

    #[OA\Get(path: '/api/stock-adjustments', summary: 'List stock adjustments', tags: ['Stock Adjustments'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listStockAdjustments(): void
    {
    }

    #[OA\Post(path: '/api/stock-adjustments', summary: 'Create stock adjustment', tags: ['Stock Adjustments'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'quantity', 'adjustment_type'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'adjustment_type', type: 'string', enum: ['increase', 'decrease']), new OA\Property(property: 'requested_by', type: 'integer'), new OA\Property(property: 'reason', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createStockAdjustment(): void
    {
    }

    #[OA\Post(path: '/api/stock-adjustments/{id}/approve', summary: 'Approve stock adjustment', tags: ['Stock Adjustments'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [new OA\Property(property: 'approved_by', type: 'integer'), new OA\Property(property: 'approval_notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function approveStockAdjustment(): void
    {
    }

    #[OA\Post(path: '/api/stock-adjustments/{id}/reject', summary: 'Reject stock adjustment', tags: ['Stock Adjustments'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(properties: [new OA\Property(property: 'approved_by', type: 'integer'), new OA\Property(property: 'approval_notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 200, description: 'OK')])]
    public function rejectStockAdjustment(): void
    {
    }

    #[OA\Get(path: '/api/product-batches', summary: 'List product batches', tags: ['Product Batches'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function listProductBatches(): void
    {
    }

    #[OA\Post(path: '/api/product-batches', summary: 'Create product batch', tags: ['Product Batches'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['product_id', 'batch_number', 'quantity'], properties: [new OA\Property(property: 'product_id', type: 'integer'), new OA\Property(property: 'batch_number', type: 'string'), new OA\Property(property: 'expired_date', type: 'string', format: 'date'), new OA\Property(property: 'quantity', type: 'number'), new OA\Property(property: 'received_date', type: 'string', format: 'date'), new OA\Property(property: 'notes', type: 'string')], type: 'object')), responses: [new OA\Response(response: 201, description: 'Created')])]
    public function createProductBatch(): void
    {
    }

    #[OA\Get(path: '/api/product-batches/expiring-soon', summary: 'List expiring product batches', tags: ['Product Batches'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'days', in: 'query', required: false, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function expiringProductBatches(): void
    {
    }

    #[OA\Get(path: '/api/assets/summary', summary: 'Get asset summary', tags: ['Asset Management'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function assetSummary(): void
    {
    }

    #[OA\Get(path: '/api/assets/low-stock-summary', summary: 'Get low stock summary', tags: ['Asset Management'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function assetLowStockSummary(): void
    {
    }

    #[OA\Get(path: '/api/assets/stock-movement-summary', summary: 'Get stock movement summary', tags: ['Asset Management'], parameters: [new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function assetStockMovementSummary(): void
    {
    }

    #[OA\Get(
        path: '/api/revenue/summary',
        summary: 'Get revenue summary with daily details',
        tags: ['Revenue Reports'],
        parameters: [
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from_date', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to_date', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'payment_method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'qris', 'transfer'])),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function revenueSummary(): void
    {
    }

    #[OA\Get(
        path: '/api/revenue/daily',
        summary: 'Get daily revenue',
        tags: ['Revenue Reports'],
        parameters: [
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'payment_method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'qris', 'transfer'])),
            new OA\Parameter(name: 'include_orders', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function dailyRevenue(): void
    {
    }

    #[OA\Get(
        path: '/api/revenue/sales',
        summary: 'Get sales report by date range with filters',
        security: [['BearerAuth' => []]],
        tags: ['Revenue Reports'],
        parameters: [
            new OA\Parameter(name: 'from_date', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to_date', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'category_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'product_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'payment_method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'qris', 'transfer'])),
            new OA\Parameter(name: 'group_by', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['day', 'store', 'category', 'product', 'payment_method'])),
            new OA\Parameter(name: 'include_orders', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function salesRevenue(): void
    {
    }

    #[OA\Post(path: '/api/payments/midtrans/webhook', summary: 'Midtrans payment webhook', tags: ['Payments'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function midtransWebhook(): void
    {
    }

    #[OA\Post(path: '/api/payments/xendit/webhook', summary: 'Xendit QRIS payment webhook', tags: ['Payments'], parameters: [new OA\Parameter(name: 'x-callback-token', in: 'header', required: false, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 401, description: 'Invalid callback token'), new OA\Response(response: 422, description: 'Missing order identifier')])]
    public function xenditWebhook(): void
    {
    }

    #[OA\Post(
        path: '/api/payments/bni-qris/webhook',
        summary: 'BNI QRIS payment webhook',
        tags: ['Payments'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object')
        ),
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function bniQrisWebhook(): void
    {
    }

    #[OA\Post(
        path: '/api/dev/bni-qris/create-test',
        summary: 'Create test BNI QRIS transaction',
        security: [['BearerAuth' => []]],
        tags: ['Payments'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['amount'],
                properties: [
                    new OA\Property(property: 'order_id', type: 'string', example: 'DEV-BNI-0001'),
                    new OA\Property(property: 'amount', type: 'number', example: 10000),
                    new OA\Property(property: 'customer_name', type: 'string', example: 'Customer Test'),
                    new OA\Property(property: 'description', type: 'string', example: 'Test QRIS BNI'),
                    new OA\Property(property: 'currency', type: 'string', example: 'IDR'),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'OK')]
    )]
    public function bniQrisCreateTest(): void
    {
    }
}
