<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_worksheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('sub_unit_id')->nullable()->constrained('sub_units')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('title');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['sub_unit_id', 'year'], 'uq_risk_worksheets_sub_unit_year');
            $table->index(['unit_id', 'year'], 'idx_risk_worksheets_unit_year');
        });

        Schema::create('risk_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_worksheet_id')->constrained('risk_worksheets', 'id', 'fk_rj_worksheet_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['risk_worksheet_id', 'order'], 'idx_rj_ws_order');
        });

        Schema::create('risk_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_job_id')->constrained('risk_jobs', 'id', 'fk_rs_job_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['risk_job_id', 'order'], 'idx_rs_job_order');
        });

        Schema::create('risk_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_stage_id')->constrained('risk_stages', 'id', 'fk_ri_stage_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('risk_statement');
            $table->boolean('is_controllable')->default(true);
            $table->unsignedSmallInteger('highest_risk_score')->default(0);
            $table->string('highest_risk_level', 30)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['risk_stage_id', 'order'], 'idx_ri_stage_order');
            $table->index(['highest_risk_score', 'highest_risk_level'], 'idx_ri_score_level');
        });

        Schema::create('risk_causes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rc_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('cause_description');
            $table->string('source', 30); // Internal | Eksternal
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rc_item_order');
        });

        Schema::create('risk_impacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rim_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('impact_description');
            $table->unsignedTinyInteger('impact_scale');
            $table->unsignedTinyInteger('likelihood_scale');
            $table->unsignedSmallInteger('risk_score');
            $table->string('risk_level', 30);
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rim_item_order');
        });

        Schema::create('risk_impact_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_impact_id')->constrained('risk_impacts', 'id', 'fk_rip_impact_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('party_name');
            $table->timestamps();

            $table->index(['risk_impact_id', 'order'], 'idx_rip_impact_order');
        });

        Schema::create('risk_existing_controls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rec_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('description');
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rec_item_order');
        });

        Schema::create('risk_control_gaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rcg_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('description');
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rcg_item_order');
        });

        Schema::create('risk_treatment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rtp_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('action_plan');
            $table->string('execution_time_label');
            $table->date('execution_start_date')->nullable();
            $table->date('execution_end_date')->nullable();
            $table->string('progress_status', 30)->default('planned');
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rtp_item_order');
        });

        Schema::create('risk_treatment_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_treatment_plan_id')->constrained('risk_treatment_plans', 'id', 'fk_rtc_rtp_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('communication_media');
            $table->string('execution_type', 20)->default('period'); // date | date_range | period
            $table->string('execution_time_label');
            $table->date('execution_date')->nullable();
            $table->date('execution_end_date')->nullable();
            $table->timestamps();

            $table->index(['risk_treatment_plan_id', 'order'], 'idx_rtc_rtp_order');
        });

        Schema::create('risk_communication_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_treatment_communication_id')->constrained('risk_treatment_communications', 'id', 'fk_rcp_comm_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('role_type', 20); // provider | receiver
            $table->string('participant_name');
            $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'fk_rcp_user_id')->nullOnDelete();
            $table->foreignId('sub_unit_id')->nullable()->constrained('sub_units', 'id', 'fk_rcp_sub_unit_id')->nullOnDelete();
            $table->timestamps();

            $table->index(['risk_treatment_communication_id', 'role_type', 'order'], 'idx_rcp_comm_role_order');
        });

        Schema::create('risk_monitorings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rm_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('monitoring_method');
            $table->string('responsible_name');
            $table->foreignId('responsible_user_id')->nullable()->constrained('users', 'id', 'fk_rm_user_id')->nullOnDelete();
            $table->string('execution_time_label');
            $table->date('execution_start_date')->nullable();
            $table->date('execution_end_date')->nullable();
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rm_item_order');
        });

        Schema::create('risk_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_item_id')->constrained('risk_items', 'id', 'fk_rinc_item_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->dateTime('occurred_at')->nullable();
            $table->string('occurred_time_label')->nullable();
            $table->text('follow_up_description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'fk_rinc_created_by')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users', 'id', 'fk_rinc_updated_by')->nullOnDelete();
            $table->timestamps();

            $table->index(['risk_item_id', 'order'], 'idx_rinc_item_order');
        });

        Schema::create('risk_incident_causes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_incident_id')->constrained('risk_incidents', 'id', 'fk_rinc_c_inc_id')->cascadeOnDelete();
            $table->foreignId('risk_cause_id')->nullable()->constrained('risk_causes', 'id', 'fk_rinc_c_cause_id')->nullOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('description');
            $table->timestamps();

            $table->index(['risk_incident_id', 'order'], 'idx_rinc_c_order');
        });

        Schema::create('risk_incident_impacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_incident_id')->constrained('risk_incidents', 'id', 'fk_rinc_i_inc_id')->cascadeOnDelete();
            $table->foreignId('risk_impact_id')->nullable()->constrained('risk_impacts', 'id', 'fk_rinc_i_impact_id')->nullOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->text('description');
            $table->timestamps();

            $table->index(['risk_incident_id', 'order'], 'idx_rinc_i_order');
        });

        Schema::create('risk_incident_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_incident_id')->constrained('risk_incidents', 'id', 'fk_rine_inc_id')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('evidence_type', 20)->default('link'); // link | file (siap multi-upload masa depan)
            $table->string('title')->nullable();
            $table->text('url')->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'fk_rine_created_by')->nullOnDelete();
            $table->timestamps();

            $table->index(['risk_incident_id', 'evidence_type', 'order'], 'idx_rine_inc_type_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_incident_evidences');
        Schema::dropIfExists('risk_incident_impacts');
        Schema::dropIfExists('risk_incident_causes');
        Schema::dropIfExists('risk_incidents');
        Schema::dropIfExists('risk_monitorings');
        Schema::dropIfExists('risk_communication_participants');
        Schema::dropIfExists('risk_treatment_communications');
        Schema::dropIfExists('risk_treatment_plans');
        Schema::dropIfExists('risk_control_gaps');
        Schema::dropIfExists('risk_existing_controls');
        Schema::dropIfExists('risk_impact_parties');
        Schema::dropIfExists('risk_impacts');
        Schema::dropIfExists('risk_causes');
        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('risk_stages');
        Schema::dropIfExists('risk_jobs');
        Schema::dropIfExists('risk_worksheets');
    }
};
