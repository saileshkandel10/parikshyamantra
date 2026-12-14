<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public institution profile. Only verified, public, active
 * institutions are visible; no member, subscription or invoice data.
 */
class InstitutionProfileController extends Controller
{
    public function __invoke(string $slug): Response
    {
        $org = Organization::where('slug', $slug)
            ->where('verification_status', 'verified')
            ->where('is_public', true)
            ->where('status', 'active')
            ->firstOrFail();

        return Inertia::render('Public/InstitutionProfile', [
            'institution' => [
                ...$org->only(['name', 'slug', 'type', 'district', 'province', 'address',
                    'description_en', 'description_ne', 'logo_path', 'cover_path',
                    'email', 'phone', 'website', 'established_year_bs']),
                'published_courses' => $org->courses()->where('status', 'published')->count(),
                'published_tests' => $org->tests()->where('status', 'published')->count(),
                'courses' => $org->courses()->where('status', 'published')
                    ->orderBy('title_en')->limit(12)
                    ->get(['id', 'title_en', 'title_ne', 'slug', 'access_type', 'price']),
            ],
        ]);
    }
}
