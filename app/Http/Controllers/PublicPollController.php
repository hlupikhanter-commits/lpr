<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmissionRequest;
use App\Services\Participation;
use Illuminate\Http\Request;

class PublicPollController extends Controller
{
    public function show(Request $request, Participation $service, string $code)
    {
        $result = $service->open($request, $code, $service->browser($request));
        if (isset($result['message'])) {
            return response()->view('public.message', ['message' => $result['message']])->header('Cache-Control', 'no-store');
        }

        return response()->view('public.poll', $result)->header('Cache-Control', 'no-store');
    }

    public function submit(SubmissionRequest $request, Participation $service, string $code)
    {
        $outcome = $service->submit($request, $code, $service->browser($request));
        if ($outcome === 'thanks') {
            return to_route('public.thanks', $code)->with('completed_code', $code);
        }

        return response()->view('public.message', ['message' => 'Вы уже прошли этот опрос']);
    }

    public function thanks(Request $request, string $code)
    {
        if ($request->session()->get('completed_code') !== $code) {
            return to_route('public.poll', $code);
        }
        $request->session()->keep('completed_code');

        return response()->view('public.message', ['message' => 'Спасибо за прохождение опроса'])->header('Cache-Control', 'no-store');
    }
}
