<?php

namespace App\Http\Controllers;

use App\Models\MaximunScores;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class MaximumScoresController extends Controller
{
    use HttpResponses;

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $user = Auth::user();

        $data = MaximunScores::where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->firstOrFail();

        return $this->success($data, 'Maximum Scores');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return Response
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        $scores = MaximunScores::where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)->first();

        if (empty($scores)) {

            MaximunScores::create([
                'sch_id' => $user->sch_id,
                'campus' => $user->campus,
                'midterm' => $request->midterm,
                'first_assessment' => $request->first_assessment,
                'second_assessment' => $request->second_assessment,
                'has_two_assessment' => $request->has_two_assessment,
                'exam' => $request->exam,
                'total' => $request->total,
            ]);

        } else {
            $scores->update([
                'midterm' => $request->midterm,
                'first_assessment' => $request->first_assessment,
                'second_assessment' => $request->second_assessment,
                'has_two_assessment' => $request->has_two_assessment,
                'exam' => $request->exam,
                'total' => $request->total,
            ]);
        }

        return $this->success(null, 'Saved Successfully');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        //
    }
}
