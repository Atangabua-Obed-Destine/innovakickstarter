<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp notices: who agreed, every message out and in, and what Meta told us about the connection. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete(); // null: a number we do not know
            $table->string('number', 20)->nullable()->index();      // digits with the country code
            $table->string('wa_user_id', 150)->nullable()->index(); // Meta's own id: a number can be missing since 2026
            $table->string('wrote_from', 150)->nullable();          // where their last message came from, when that is not the number above
            $table->string('name', 120)->nullable();                // the WhatsApp name of an unknown number
            $table->timestamp('agreed_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->boolean('evening')->default(false);
            $table->string('source', 20)->nullable();               // where they agreed
            $table->string('problem', 30)->nullable();              // WhatsApp cannot reach the number
            $table->timestamp('last_in_at')->nullable();            // opens the 24 hours for free writing
            $table->timestamp('thanked_at')->nullable();            // the last "your message reached the team"
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->nullable()->constrained('whatsapp_contacts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('direction', 3);                         // out | in
            $table->string('kind', 30);                             // a key of Texts::ALL, or reply, thanks, stopped, hello, text, button, other
            $table->string('key', 90)->nullable()->unique();        // never the same notice twice
            $table->string('subject', 80)->nullable()->index();     // newer news about the same thing replaces what still waits
            $table->uuid('notification_id')->nullable()->index();
            $table->string('code', 16)->nullable()->unique();       // the short link /w/{code}
            $table->string('url', 255)->nullable();                 // where it leads, without the domain
            $table->json('values')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 12);                           // out: waiting sending sent delivered read failed skipped | in: received handled
            $table->string('reason', 30)->nullable();               // why it was skipped
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('send_after')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('sent_to', 150)->nullable();             // the number (or Meta's id) it really went to
            $table->string('template', 60)->nullable();             // null: free text inside the 24 hours
            $table->string('wamid', 191)->nullable()->unique();
            $table->string('context_wamid', 191)->nullable();
            $table->string('error_code', 20)->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('opened_at')->nullable();             // the button in the message was used
            $table->timestamp('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'send_after']);
            $table->index(['contact_id', 'id']);
        });

        Schema::create('whatsapp_states', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_contacts');
        Schema::dropIfExists('whatsapp_states');
    }
};
