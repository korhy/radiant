import { execFileSync } from 'node:child_process';

/**
 * The suite runs against its own SQLite file, separate from the PHPUnit one so a run never
 * disturbs the other. The project has no fixtures, so the schema is built here along with one
 * row per homepage section: an empty table hides its whole section from the audit.
 */
const env = {
    ...process.env,
    APP_ENV: 'test',
    APP_DEBUG: '0',
    DATABASE_URL: 'sqlite:///%kernel.project_dir%/var/e2e.db',
};

function console_(...args) {
    return execFileSync('php', ['bin/console', ...args], { env, stdio: 'pipe' }).toString();
}

const rows = [
    "INSERT INTO app (slug, label, route, position) VALUES ('taquin', 'Taquin', 'taquin', 1)",
    `INSERT INTO app (slug, label, url, position)
     VALUES ('gestion-bachelor', 'Planning Educ’', 'https://gestion-bachelor.clementboudinel.fr/', 2)`,
    `INSERT INTO app (slug, label, url, under_construction, position)
     VALUES ('pharenos', 'Pharenos', 'https://preprod-pharenos.clementboudinel.fr/', true, 3)`,
    `INSERT INTO site_content (about_text, cv_file_name, cv_original_name)
     VALUES ('Développeur **Symfony** convaincu.', 'cv.pdf', 'CV.pdf')`,
    `INSERT INTO experience (company, position, description, start_date, end_date, tags)
     VALUES ('Acme', 'Développeur', '<p>Maintenance</p><ul><li>Refonte</li></ul>', '2018-02-21', NULL, '{"tags":["PHP","Symfony"]}')`,
    // The thumbnail steps out of the git-ignored upload directory to reach a committed image.
    `INSERT INTO personal_project (name, description, url, file_name, tags)
     VALUES ('Projet', 'Un projet.', 'https://example.test', '../moi.jpeg', '{"tags":["PHP"]}')`,
];

export default function globalSetup() {
    // The server runs without debug, so it never recompiles a template edited since the last run.
    console_('cache:clear', '--no-interaction');
    console_('doctrine:schema:drop', '--force', '--full-database', '--no-interaction');
    console_('doctrine:schema:create', '--no-interaction');
    rows.forEach((sql) => console_('doctrine:query:sql', sql));
}
