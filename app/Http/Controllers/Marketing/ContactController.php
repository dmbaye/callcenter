<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\ContactMessageRequest;
use App\Mail\ContactMessageReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    public function store(ContactMessageRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Mail::to(config('marketing.contact_email'))->send(new ContactMessageReceived($data));

        return back()->with('status', __('Thanks — we will get back to you within one business day.'));
    }
}
