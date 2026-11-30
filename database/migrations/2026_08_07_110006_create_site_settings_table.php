<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('school_name');
            $table->string('logo')->nullable();
            $table->string('icon')->nullable();
            $table->string('principal_signature')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            // WhatsApp chat button (public site): international digits only, e.g. 923352977902; NULL = button hidden
            $table->string('whatsapp_number', 15)->nullable();
            $table->string('whatsapp_message', 255)->nullable(); // default text for wa.me ?text=
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('registration_no')->nullable();
            $table->string('established_year')->nullable();
            $table->string('admission_prefix', 10)->nullable()->default('SCH'); // New Field Added
            $table->string('header_note')->nullable();
            $table->string('footer_note')->nullable();
            // T340a: tagline + theme (defaults = today's look); login_* columns are used by T340b
            $table->string('tagline', 150)->nullable();
            $table->string('theme_palette', 30)->default('default');
            $table->string('primary_color', 7)->default('#008cff');
            $table->string('accent_color', 7)->default('#ffb020');
            $table->string('font_family', 40)->default('roboto');
            $table->string('sidebar_style', 10)->default('light');
            $table->string('login_heading', 150)->nullable();
            $table->string('login_message', 255)->nullable();
            $table->string('login_background')->nullable();
            // Certificates: head of institution (name/title under the signature), stamp image, custom types + edited wording (JSON)
            $table->string('head_name', 100)->nullable();
            $table->string('head_title', 60)->nullable()->default('Principal');
            $table->string('school_stamp')->nullable();
            $table->json('certificate_types')->nullable();
            // Dashboard shortcuts: JSON {"carousel":[route keys],"chips":[chip keys]}; NULL = defaults (admin picks them in Site Settings)
            $table->json('dashboard_shortcuts')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
