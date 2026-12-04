<?php

namespace App\Http\Controllers;

use App\Events\DriverApplicationSubmitted;
use App\Http\Requests\StoreDriverAppRequest;
use App\Http\Requests\UpdateDriverAppRequest;
use App\Models\DriverApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class DriverAppController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): mixed
    {
        return Inertia::render('admin/Driver Application/driver-applications', [
            'applications' => DriverApp::query()
                ->latest()
                ->get([
                    'id',
                    'full_name',
                    'phone_number',
                    'license_number',
                    'license_type',
                    'license_expiry_date',
                    'status',
                    'created_at',
                ]),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): mixed
    {
        return Inertia::render('DriverApp/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreDriverAppRequest $request): mixed
    {
        $validatedData = $request->validated();

        $driverApp = DriverApp::create([
            'full_name' => $validatedData['full_name'],
            'phone_number' => $validatedData['phone_number'],
            'license_number' => $validatedData['license_number'],
            'license_type' => $validatedData['license_type'],
            'license_expiry_date' => $validatedData['license_expiry_date'],
        ]);

        $driverApp->applicationsDocuments()->create([
            'license_front_image_path' => $validatedData['license_front_image_path'],
            'license_back_image_path' => $validatedData['license_back_image_path'],
            'supporting_document_path' => $validatedData['supporting_document_path'],
        ]);

        $driverApp = DriverApp::findOrFail($driverApp->id);
        DriverApplicationSubmitted::dispatch($driverApp);

        return response()->json($driverApp, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): mixed
    {
        return response()->json(DriverApp::findOrFail($id));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id): mixed
    {
        return Inertia::render('DriverApp/Edit', [
            'driverApp' => DriverApp::findOrFail($id),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDriverAppRequest $request, string $id): mixed
    {
        $driverApp = DriverApp::findOrFail($id);
        $driverApp->update($request->validated());

        return response()->json($driverApp);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): mixed
    {
        $driverApp = DriverApp::findOrFail($id);
        $driverApp->delete();

        return response()->json(['message' => 'Driver app deleted successfully'], 204);
    }

    /**
     * Approve the specified resource.
     */
    public function approve(DriverApp $driverApp): RedirectResponse
    {
        DB::transaction(function () use ($driverApp): void {
            $application = DriverApp::query()
                ->lockForUpdate()
                ->findOrFail($driverApp->id);

            if ($application->status !== 'pending') {
                throw ValidationException::withMessages([
                    'application' => 'Only pending applications can be approved',
                ]);
            }

            $application->driver()->create([
                'license_number' => $application->license_number,
                'phone_number' => $application->phone_number,
                'status' => 'approved',
            ]);

            $application->update(['status' => 'approved']);
        });

        return Redirect::route('drivers.index')
            ->with('success', 'Driver application approved.');
    }

    public function decline(DriverApp $driverApp)
    {
        DB::transaction(function () use ($driverApp): void {
            $application = DriverApp::query()
                ->lockForUpdate()
                ->findOrFail($driverApp->id);

            if ($application->status !== 'pending') {
                throw ValidationException::withMessages([
                    'application' => 'Only pending applications can be rejected.',
                ]);
            }

            $application->update([
                'status' => 'rejected',
                'rejected_at' => now(),
            ]);
        });

        return Redirect::back();
    }
}
