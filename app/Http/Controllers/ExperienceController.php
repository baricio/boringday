<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExperienceResource;
use App\Services\Sympla\SymplaClient;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExperienceController extends Controller
{
    public function __invoke(SymplaClient $sympla): AnonymousResourceCollection
    {
        return ExperienceResource::collection($sympla->todayExperiences());
    }
}
