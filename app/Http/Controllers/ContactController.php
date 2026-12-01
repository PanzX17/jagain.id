<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    // Public form on the landing page. Throttled in routes/web.php; messages are only stored, not emailed.
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'name.required' => 'Isi nama Anda.',
            'email.required' => 'Isi alamat email.',
            'email.email' => 'Format email tidak valid.',
            'message.required' => 'Tulis pesan Anda.',
            'message.min' => 'Pesan minimal 10 karakter.',
            'message.max' => 'Pesan maksimal 2.000 karakter.',
        ]);

        ContactMessage::create($data + ['ip_address' => $request->ip()]);

        $text = 'Terima kasih, pesan Anda sudah kami terima.';

        return $request->expectsJson()
            ? response()->json(['message' => $text], 201)
            : redirect(route('landing') . '#kontak')->with('contact_status', $text);
    }
}
