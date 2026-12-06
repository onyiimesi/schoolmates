<?php

namespace App\Http\Controllers;

use App\Http\Requests\CodeConductRequest;
use App\Models\CodeCoduct;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class CodeConductController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(CodeConductRequest $request)
    {
        $request->validated($request->all());
        $user = Auth::user();

        $code = CodeCoduct::create([
            'sch_id' => $user->sch_id,
            'campus' => $user->campus,
            'rule' => $request->rule,
            'description' => $request->description,
            'apply_to' => $request->apply_to,
        ]);

        return [
            'status' => 'true',
            'message' => 'Created Successfully',
            'data' => $code,
        ];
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
