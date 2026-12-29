<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Full-text index for board search: an SQLite FTS5 table whose rowid is the job's id. The trigram tokenizer
 * finds any part of a word ("kube" finds "Kubernetes"), without regard to case or accents. Triggers keep it
 * in step with job_postings and with company names.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = 'new.id, new.title, (SELECT name FROM companies WHERE id = new.company_id), '
            .'new.location_text, new.description';
        DB::unprepared(<<<SQL
            CREATE VIRTUAL TABLE job_search USING fts5(
                title, company, location, description, tokenize = 'trigram remove_diacritics 1'
            );

            INSERT INTO job_search (rowid, title, company, location, description)
            SELECT j.id, j.title, c.name, j.location_text, j.description
            FROM job_postings j LEFT JOIN companies c ON c.id = j.company_id;

            CREATE TRIGGER job_search_insert AFTER INSERT ON job_postings BEGIN
                INSERT INTO job_search (rowid, title, company, location, description)
                VALUES ({$row});
            END;

            CREATE TRIGGER job_search_update
            AFTER UPDATE OF title, company_id, location_text, description ON job_postings BEGIN
                DELETE FROM job_search WHERE rowid = old.id;
                INSERT INTO job_search (rowid, title, company, location, description)
                VALUES ({$row});
            END;

            CREATE TRIGGER job_search_delete AFTER DELETE ON job_postings BEGIN
                DELETE FROM job_search WHERE rowid = old.id;
            END;

            CREATE TRIGGER job_search_company AFTER UPDATE OF name ON companies BEGIN
                UPDATE job_search SET company = new.name
                WHERE rowid IN (SELECT id FROM job_postings WHERE company_id = new.id);
            END;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER job_search_company;
            DROP TRIGGER job_search_delete;
            DROP TRIGGER job_search_update;
            DROP TRIGGER job_search_insert;
            DROP TABLE job_search;
            SQL);
    }
};
