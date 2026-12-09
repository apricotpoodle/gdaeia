<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/** Active les droits sur les seules DAE affectées à une assistante. */
final class AddApplicationformAssistantPermissions extends BaseMigration
{
    public function up(): void
    {
        $this->execute(
            "INSERT INTO permissions (resource, action, label) VALUES
             ('applicationforms', 'read_as_assistant', 'Consulter une DAE comme assistante désignée'),
             ('applicationforms', 'update_as_assistant', 'Modifier un brouillon comme assistante désignée')
             ON DUPLICATE KEY UPDATE id = id",
        );
        $actions = "resource = 'applicationforms' AND action IN ('read_as_assistant', 'update_as_assistant')";
        $this->execute(
            "INSERT INTO permission_scopes (permission_id, scope_type)
             SELECT id, 'unscoped' FROM permissions WHERE {$actions}
             ON DUPLICATE KEY UPDATE scope_type = 'unscoped'",
        );
        $this->execute(
            "INSERT INTO role_permissions (role_id, permission_id, scope_type)
             SELECT roles.id, permissions.id, 'unscoped' FROM permissions
             INNER JOIN roles ON roles.id = 2 WHERE {$actions}
             ON DUPLICATE KEY UPDATE scope_type = 'unscoped'",
        );
        $this->execute(
            "INSERT INTO field_authorizations (role_id, resource, target_type, target, access_level)
             SELECT id, 'Applicationforms', 'field', 'assistant_id', 'EDIT' FROM roles WHERE id = 2
             AND EXISTS (
                 SELECT 1 FROM field_authorizations
                 WHERE role_id = roles.id AND resource = 'Applicationforms' AND target_type = 'field'
             )
             ON DUPLICATE KEY UPDATE access_level = 'EDIT'",
        );
    }

    /** Préserve les réglages administrables qui ont pu être personnalisés après activation. */
    public function down(): void
    {
    }
}
