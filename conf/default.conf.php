<?php

/**
 * SeablastConfiguration structure accepts all values, however only the expected ones are processed.
 * The usage of constants defined in the SeablastConstant class is encouraged for the sake of hinting within IDE.
 */

declare(strict_types=1);

use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;

return static function (SeablastConfiguration $SBConfig): void {
    $SBConfig->flag
        ->activate(SeablastConstant::FLAG_WEB_RUNNING) // debug
        ->activate(SeablastConstant::FLAG_CLIENT_ERROR_LOGGING)
        ->activate(SeablastConstant::FLAG_LOG_REVERSE_DNS)
        ->deactivate(SeablastConstant::ADMIN_MAIL_ENABLED) // default is not sending emails to admin
        ->deactivate(SeablastConstant::USER_MAIL_ENABLED) // default is not sending emails to users
    ;
    $SBConfig
        // Environment
        ->setString(SeablastConstant::SB_CACHE_CONTROL, 'no-store')
        ->setString(SeablastConstant::SB_CSP_MODE, 'report-only')
        ->setString(SeablastConstant::SB_CSP_REPORT_URI, '')
        ->setArrayString(SeablastConstant::SB_FRAME_ANCESTORS, ["'self'"])
        ->setString(SeablastConstant::SB_REFERRER_POLICY, 'strict-origin-when-cross-origin')
        ->setInt(SeablastConstant::SB_ERROR_REPORTING, E_ALL & ~E_NOTICE)
        ->setArrayString(SeablastConstant::SB_SESSION_AUTO_COOKIE_NAMES, ['sbLanguage', 'sbRememberMe'])
        ->setInt(SeablastConstant::SB_SESSION_SET_COOKIE_LIFETIME, 60 * 60 * 24 * 2) // 2 days
        ->setInt(SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_LIFETIME, 60 * 60 * 3) // 3 hours
        ->setString(SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_SAMESITE, 'Lax')
        ->setString(SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_DOMAIN, '')
        ->setArrayString(SeablastConstant::SB_TRUSTED_PROXIES, [])
        //->setString(SeablastConstant::SB_SESSION_SET_COOKIE_PARAMS_PATH, '/') // app path is set in SeablastController
        ->setInt(SeablastConstant::SB_SETLOCALE_CATEGORY, LC_CTYPE)
        ->setString(SeablastConstant::SB_SETLOCALE_LOCALES, 'cs_CZ.UTF-8')
        ->setString(SeablastConstant::SB_ENCODING, 'UTF-8')
        ->setString(SeablastConstant::SB_CHARSET_DATABASE, 'utf8')
        ->setString(SeablastConstant::SB_INI_SET_SESSION_USE_STRICT_MODE, '1')
        ->setString(SeablastConstant::SB_INI_SET_DISPLAY_ERRORS, '0') // errors only in the log; override locally
        ->setArrayString(SeablastConstant::DEBUG_IP_LIST, []) // default list with IPs to show Tracy
        ->setInt(SeablastConstant::SB_LOGGING_LEVEL, 3) // log warnings and more severe events
        ->setString(SeablastConstant::SB_LOG_DIRECTORY, APP_DIR . '/log') // change of the log location is possible
        ->setInt(SeablastConstant::SB_CLIENT_ERROR_CLIENT_PER_MINUTE, 20)
        ->setInt(SeablastConstant::SB_CLIENT_ERROR_APP_PER_MINUTE, 100)
        ->setInt(SeablastConstant::SB_CLIENT_ERROR_APP_PER_HOUR, 1000)
        ->setArrayString(SeablastConstant::ADMIN_MENU, [
            'User management' => '/poseidon?t=users&condition%5B%5D=4%7C3',
            'Logout' => '/user/?logout',
        ])
        ->setInt(SeablastConstant::ADMIN_TABLE_MAX_ROWS, 250)
        // Database
        // Does not have to be 'testing' expected by the automatic GitHub tests as environment is set in the unit tests
        // like this: `$setup->getConfiguration()->setString(SeablastConstant::SB_PHINX_ENVIRONMENT, 'testing');`
        ->setString(SeablastConstant::SB_PHINX_ENVIRONMENT, 'development')
        // Latte templates
        ->setString(SeablastConstant::LATTE_TEMPLATE, 'views')
        ->setString(SeablastConstant::LATTE_CACHE, APP_DIR . '/cache')
        // Issue CSRF tokens only when a browser explicitly requests a protected interaction.
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/api/sb/csrf',
            [
                'model' => '\\Seablast\\Seablast\\Apis\\ApiCsrfTokenModel',
                'session' => 'auto',
            ]
        )
        // Error API is always available (if not overridden)
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/api/sb/error', // todo demonstrate in SB-dist
            [
                'model' => '\Seablast\Seablast\Apis\ApiErrorModel',
            ]
        )
        // Error page is always available (if not overridden)
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/error', // todo demonstrate in SB-dist
            [
                'session' => 'auto',
                'template' => 'error',
                'model' => '\Seablast\Seablast\Models\ErrorModel',
            ]
        )
        // Administration page
        // No upload fields are enabled until the application registers ADMIN_UPLOAD_FIELDS for a table.
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/api/sb/table-upload',
            [
                'model' => '\Seablast\Seablast\Admin\ApiTableUploadModel',
                'roleIds' => '1, 2',
            ]
        )
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/api/sb/poseidon', // page slug, i.e. URL representation
            [
                'code' => 't', // tablename GET parameter t is required
                'model' => '\Seablast\Seablast\Admin\ApiTableUpdateModel',
                'roleIds' => '1, 2', // only admins (not users)
            ]
        )
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/api/sb/table-row',
            [
                'code' => 't',
                'model' => '\Seablast\Seablast\Admin\ApiTableRowUpdateModel',
                'roleIds' => '1, 2',
            ]
        )
        ->setArrayArrayString(
            SeablastConstant::APP_MAPPING,
            '/poseidon', // page slug, i.e. URL representation
            [
                'template' => 'admin', // template used by the View component  //TODO update admin.latte
                'model' => '\Seablast\Seablast\Admin\AdminModel',
                'roleIds' => '1, 2', // only admins (not users)
            ]
        )
        // Default SMTP parameters
        ->setString(SeablastConstant::SB_SMTP_HOST, 'localhost')
        ->setInt(SeablastConstant::SB_SMTP_PORT, 25)
        ->setString(SeablastConstant::SB_SMTP_USERNAME, '')
        ->setString(SeablastConstant::SB_SMTP_PASSWORD, '')
        // User roles according to Seablast/Auth // TODO get rid of these?
        ->setInt(SeablastConstant::USER_ROLE_ADMIN, 1)
        ->setInt(SeablastConstant::USER_ROLE_EDITOR, 2)
        ->setInt(SeablastConstant::USER_ROLE_USER, 3)
    ;

    // Deprecated since 0.2.24. Keep the published paths for clients using earlier releases.
    $routes = $SBConfig->getArrayArrayString(SeablastConstant::APP_MAPPING);
    foreach (['csrf', 'error', 'poseidon'] as $name) {
        $SBConfig->setArrayArrayString(SeablastConstant::APP_MAPPING, '/api/' . $name, $routes['/api/sb/' . $name]);
    }
};
