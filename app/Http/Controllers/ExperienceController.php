<?php

namespace App\Http\Controllers;

use App\Actions\ListTodayExperiences;
use App\Http\Requests\ListExperiencesRequest;
use App\Http\Resources\ExperienceResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExperienceController extends Controller
{
    public function __invoke(ListExperiencesRequest $request, ListTodayExperiences $listTodayExperiences): AnonymousResourceCollection
    {
        return ExperienceResource::collection($listTodayExperiences->handle($request->city()));
    }
}
