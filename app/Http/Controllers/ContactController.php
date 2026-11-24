<?php
// app/Http/Controllers/ContactController.php

namespace App\Http\Controllers;

use App\Mail\ContactMessageMail;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    // -------------------------------------------------------
    // POST /contact  (landing page "Send us a Message")
    // Emails the message to config('mail.contact_address').
    // -------------------------------------------------------
    public function send(Request $request): JsonResponse
    {
        // Honeypot: real visitors never see or fill this field
        if (filled($request->input('website'))) {
            return response()->json(['message' => 'Thanks! Your message has been sent.']);
        }

        $data = $request->validate([
            'first_name' => InputRules::name(),
            'last_name'  => InputRules::name(),
            'email'      => InputRules::email(),
            'message'    => array_merge(InputRules::text(InputRules::LONG_TEXT), ['min:10']),
        ], [
            'message.min' => 'Please tell us a little more (at least 10 characters).',
        ]);

        try {
            Mail::to(config('mail.contact_address'))->send(new ContactMessageMail(
                trim($data['first_name']),
                trim($data['last_name']),
                trim($data['email']),
                trim($data['message']),
            ));
        } catch (\Throwable $e) {
            Log::error('Contact form mail failed', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => "We couldn't send your message right now. Please try again in a moment.",
            ], 503);
        }

        return response()->json(['message' => "Thanks! Your message has been sent. We'll get back to you soon."]);
    }
}
