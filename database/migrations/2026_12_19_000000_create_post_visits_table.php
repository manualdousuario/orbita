<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Última visita de cada usuário a cada post, para destacar comentários novos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_visits', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->timestamp('visited_at');

            // Uma linha por (usuário, post): a gravação é um upsert nessa chave.
            $table->primary(['user_id', 'post_id']);

            // A limpeza periódica apaga visitas antigas.
            $table->index('visited_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_visits');
    }
};
