<?php
require __DIR__ . '/../src/classes/Database.php';
require __DIR__ . '/../src/classes/Fixture.php';
class TransferStatement extends PDOStatement {
    public function __construct(private array $rows = [], private int $count = 0) {}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function rowCount(): int { return $this->count; }
}
class TransferDatabase extends TennisApp\Database {
    public array $rows = [['Userid'=>1,'time'=>'08:30','court'=>17], ['Userid'=>1,'time'=>'09:30','court'=>6]];
    public array $participants = [1,2];
    public bool $committed = false;
    public bool $rolledBack = false;
    public array $updates = [];
    public function __construct() {}
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { $this->committed = true; return true; }
    public function rollBack(): bool { $this->rolledBack = true; return true; }
    public function runSQL(string $sql, ?array $arguments = null) {
        if (str_contains($sql, 'SELECT Userid FROM FixtureParticipants')) return new TransferStatement($this->participants);
        if (str_contains($sql, 'SELECT Userid, LEFT')) return new TransferStatement($this->rows);
        if (!str_contains($sql, 'UPDATE CourtBookings SET Userid')) throw new Exception('Unexpected query, potentially updating credit');
        $this->updates[] = $arguments;
        return new TransferStatement([], count($this->rows));
    }
}
function fixture($db) {
    $r = new ReflectionClass(TennisApp\Fixture::class);
    $f = $r->newInstanceWithoutConstructor();
    $r->getProperty('pdo')->setValue($f, $db);
    $r->getProperty('fixtureId')->setValue($f, 42);
    return $f;
}
function check($condition) { if (!$condition) throw new Exception('Test failed'); }
$expected = [['time'=>'08:30','court'=>17], ['time'=>'09:30','court'=>6]];
$db = new TransferDatabase();
check(fixture($db)->transferParticipantBookings(1,2,$expected) === 2);
check($db->committed && $db->updates === [[2,42,1]]);
foreach (['recipient','stale','empty','participant','same'] as $case) {
    $db = new TransferDatabase();
    if ($case === 'recipient') $db->rows[1]['Userid'] = 2;
    if ($case === 'empty') $db->rows = [];
    if ($case === 'participant') $db->participants = [1];
    try {
        fixture($db)->transferParticipantBookings(1, $case === 'same' ? 1 : 2, $case === 'stale' ? [] : $expected);
        throw new Exception('Invalid transfer accepted');
    } catch (InvalidArgumentException $e) {
        check(!$db->committed && !$db->updates);
        if ($case !== 'same') check($db->rolledBack);
    }
}
echo "Transfer tests passed: success, recipient conflict, stale bookings, empty source, missing participant, self-transfer.\n";
