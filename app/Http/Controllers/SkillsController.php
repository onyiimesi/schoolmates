<?php

namespace App\Http\Controllers;

use App\Http\Requests\SkillsRequest;
use App\Http\Resources\SkillsResource;
use App\Models\Skills;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class SkillsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $user = Auth::user();

        $skills = SkillsResource::collection(
            Skills::where('sch_id', $user->sch_id)
                ->where('campus', $user->campus)->get()
        );

        return [
            'status' => 'true',
            'message' => 'Skills',
            'data' => $skills,
        ];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(SkillsRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();

        $skill = Skills::where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->where('skill_type', $request->skill_type)->first();
        if (empty($skill)) {
            $skills = Skills::create([
                'sch_id' => $user->sch_id,
                'campus' => $user->campus,
                'skill_type' => $request->skill_type,
                'attribute' => $request->attribute,
            ]);

            return [
                'status' => 'true',
                'message' => 'Added Successfully',
                'data' => $skills,
            ];
        }

        if (! empty($skill)) {
            $skill->update([
                'attribute' => $request->attribute,
            ]);

            return [
                'status' => 'true',
                'message' => 'Added Successfully',
                'data' => $skill,
            ];
        }

        return null;

    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show(Skills $skill)
    {
        $skills = new SkillsResource($skill);

        return [
            'status' => 'true',
            'message' => '',
            'data' => $skills,
        ];
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function update(Request $request, Skills $skill)
    {
        $skill->update($request->all());

        $skills = new SkillsResource($skill);

        return [
            'status' => 'true',
            'message' => 'Updated Successfully',
            'data' => $skills,
        ];
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy(Skills $skill)
    {
        $skill->delete();

        return response(null, 204);
    }
}
