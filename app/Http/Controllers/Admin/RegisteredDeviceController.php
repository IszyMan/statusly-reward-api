<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisteredDeviceController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:64', 'regex:/\A[a-fA-F0-9]+\z/'],
        ]);

        $search = strtolower(trim($data['search'] ?? ''));

        $query = DB::table('app_activity_events')
            ->select('installation_hash')
            ->selectRaw('MAX(occurred_at) AS last_activity_at')
            ->groupBy('installation_hash');

        if ($search !== '') {
            $query->where('installation_hash', 'like', $search.'%');
        }

        $installations = $query
            ->orderByDesc('last_activity_at')
            ->orderBy('installation_hash')
            ->paginate(20)
            ->withQueryString();
            
        $profiles = DB::table('app_activity_installations')
            ->whereIn('installation_hash', $installations->pluck('installation_hash'))
            ->get()
            ->keyBy('installation_hash');    

        return view('admin.devices.registered', compact(
            'installations',
            'search',
            'profiles',
        ));
    }

    public function show(string $installation): View
    {
        $query = DB::table('app_activity_events')
            ->where('installation_hash', $installation);

        abort_unless((clone $query)->exists(), 404);

        $lastActivity = (clone $query)->max('occurred_at');

        $launches = (clone $query)
            ->where('event', 'app_opened')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(10, ['id', 'occurred_at'], 'launches_page')
            ->withQueryString();

        $events = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(
                25,
                ['id', 'event', 'screen', 'media_type', 'occurred_at'],
                'events_page',
            )
            ->withQueryString();

        return view('admin.devices.activity', compact(
            'installation',
            'lastActivity',
            'launches',
            'events',
        ));
    }
}