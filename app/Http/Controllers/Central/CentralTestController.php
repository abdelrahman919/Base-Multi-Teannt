<?php

use App\Http\Controllers\Controller;

class CentralTestController extends Controller
{
    public function index()
    {
        return response()->json(['message' => 'Central test endpoint is working']);
    }
}
