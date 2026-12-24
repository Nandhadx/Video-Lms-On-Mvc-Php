<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use App\Services\InstallerService;
use Core\Controller;
use PDOException;

final class InstallerController extends Controller
{
    public function show(): void
    {
        $this->render(InstallerService::status(), InstallerService::formDefaults());
    }

    public function install(): void
    {
        set_time_limit(300);
        $status = InstallerService::status();
        $values = InstallerService::formDefaults();
        foreach (['db_host', 'db_port', 'db_name', 'db_user'] as $field) {
            if (isset($_POST[$field]) && \is_string($_POST[$field])) {
                $values[$field] = trim($_POST[$field]);
            }
        }

        if (!\in_array($status, ['empty', 'unavailable'], true)) {
            $this->render($status, $values);
        }

        try {
            InstallerService::install($_POST);
            flash('success', 'Installation complete. All six demo accounts use the password Demo@123.');
            redirect('login');
        } catch (\InvalidArgumentException $error) {
            $this->render(InstallerService::status(), $values, $error->getMessage(), 422);
        } catch (PDOException $error) {
            error_log('Installer database connection failed: ' . $error->getMessage());
            $this->render(InstallerService::status(), $values, 'Database setup failed. Check the host, credentials, and MySQL database-creation privileges.', 500);
        } catch (\RuntimeException $error) {
            error_log('Installer failed: ' . $error->getMessage());
            $this->render(InstallerService::status(), $values, $error->getMessage(), 500);
        }
    }

    private function render(string $status, array $values, ?string $error = null, int $httpStatus = 200): never
    {
        http_response_code($httpStatus);
        $title = 'Install Video LMS';
        require ROOT_PATH . '/views/public/install.php';
        exit;
    }
}
