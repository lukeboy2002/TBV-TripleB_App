<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Polls in de chat (app): een vraag met keuzes bij een chatbericht, en wie waarop stemde.
     */
    public function up(): void
    {
        Schema::create('chat_polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_message_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('question');
            $table->boolean('allows_multiple')->default(false);
            $table->timestamps();
        });

        Schema::create('chat_poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_poll_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->unsignedTinyInteger('position');
            $table->timestamps();
        });

        Schema::create('chat_poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_poll_option_id')->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['chat_poll_option_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_poll_votes');
        Schema::dropIfExists('chat_poll_options');
        Schema::dropIfExists('chat_polls');
    }
};
