<?php
// Run against a migrated local test schema using TENNIS_TEST_DSN, TENNIS_TEST_USER
// and TENNIS_TEST_PASSWORD. All test rows live in connection-local temporary tables.
require __DIR__ . '/../vendor/autoload.php';

use TennisApp\Automate;
use TennisApp\Database;
use TennisApp\Model;

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new Database(getenv('TENNIS_TEST_DSN') ?: throw new RuntimeException('Set TENNIS_TEST_DSN'),
    getenv('TENNIS_TEST_USER') ?: '', getenv('TENNIS_TEST_PASSWORD') ?: '');
foreach (['Users', 'Fixtures', 'FixtureParticipants'] as $table) {
    $db->exec("CREATE TEMPORARY TABLE fixture_test_template LIKE $table");
    $db->exec("CREATE TEMPORARY TABLE $table LIKE fixture_test_template");
    $db->exec("DROP TEMPORARY TABLE fixture_test_template");
}
$db->exec("INSERT INTO Users (FirstName, LastName, EmailAddress) VALUES
    ('First', 'Yes', 'yes@example.test'), ('Second', 'No', 'no@example.test'), ('Third', 'Pending', 'pending@example.test')");
$db->exec("INSERT INTO Fixtures (Seriesid, FixtureOwner, FixtureDate, FixtureTime)
    VALUES (1, 1, '2026-12-26', '08:30')");
$db->exec("INSERT INTO FixtureParticipants (Fixtureid, Userid, WantsToPlay) VALUES (1,1,1),(1,2,0),(1,3,NULL)");

$model = new class($db) extends Model {
    public array $deliveries = [];
    public bool $interrupt = true;

    public function __construct(Database $db) { $this->db = $db; }
    public function getEmail() { return $this; }

    public function sendEmail($replyTo, $to, $subject, $html, $plain, $cc, $seriesId): bool
    {
        if ($this->interrupt && $to === 'no@example.test') {
            throw new PHPMailer\PHPMailer\Exception('Simulated SMTP interruption');
        }
        $this->deliveries[] = compact('to', 'subject', 'plain');
        return true;
    }
};
$automation = new Automate();
$fixture = $model->getFixture(1);
verify(!$fixture->getBasicFixtureData()['Skipped'], 'New fixtures should be active');
$fixture->setSkipped(true, 'The club will be closed.');
try {
    $automation->sendEmails($model, 1, Automate::EMAIL_INVITATION);
    throw new RuntimeException('Expected an interrupted send');
} catch (PHPMailer\PHPMailer\Exception $e) {
    verify(count($fixture->pendingSkipRecipients()) === 2, 'Only successful deliveries should be recorded');
}
$model->interrupt = false;
$automation->sendEmails($model, 1, Automate::EMAIL_INVITATION);
foreach ([Automate::EMAIL_INVITATION, Automate::EMAIL_BOOKING, Automate::EMAIL_UPDATE,
    Automate::EMAIL_CANCEL, Automate::EMAIL_DROPOUT, Automate::EMAIL_NOW_PLAYING] as $type) {
    $automation->sendEmails($model, 1, $type);
}
verify(array_column($model->deliveries, 'to') === ['yes@example.test', 'no@example.test', 'pending@example.test'],
    'Each fixture participant should receive one closure notice');
verify($model->deliveries[0]['subject'] === 'No tennis on Saturday 26 December' &&
    str_contains($model->deliveries[0]['plain'], "You won't need to book a court this week."), 'Closure notice wording');
$fixture->setSkipped(false, '');
verify(!$fixture->getBasicFixtureData()['Skipped'] && $fixture->getWantsToPlay(1) === 1, 'Restore preserves replies');
echo "Skipped fixture tests passed.\n";
