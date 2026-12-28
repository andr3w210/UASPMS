<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Transport Officer');

$mainDb = db();
$tripDb = trip_db();
$page_title = 'Trip Tickets';
$body_class = 'trip-tickets-workbench';
$suppress_standard_page_header = true;
$flash = get_flash();
$errors = [];
$tickets = [];
$isAdministrator = current_user_role() === 'Administrator';

if (!$mainDb) {
    $errors[] = 'Unable to connect to the main database.';
}
if (!$tripDb) {
    $errors[] = 'Unable to connect to the trip ticket database. Import `database/081_trip_ticket_module.sql` first.';
}

if ($tripDb) {
    $sql = "
        SELECT
            t.id,
            t.trip_ticket_no,
            t.ris_no,
            t.departure_date,
            t.return_date,
            t.departure_time,
            t.vehicle_plate_no,
            t.vehicle_name,
            t.driver_name,
            t.destination,
            t.status,
            t.distance_traveled,
            t.liters_requested,
            COUNT(p.id) AS passenger_count
        FROM trip_tickets t
        LEFT JOIN trip_ticket_passengers p ON p.trip_ticket_id = t.id
        GROUP BY
            t.id,
            t.trip_ticket_no,
            t.ris_no,
            t.departure_date,
            t.return_date,
            t.departure_time,
            t.vehicle_plate_no,
            t.vehicle_name,
            t.driver_name,
            t.destination,
            t.status,
            t.distance_traveled,
            t.liters_requested
        ORDER BY t.departure_date DESC, t.departure_time DESC, t.id DESC
    ";
    $result = $tripDb->query($sql);
    if ($result) {
        $tickets = $result->fetch_all(MYSQLI_ASSOC);
    } else {
        $errors[] = 'Unable to load trip tickets.';
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';
$tripTicketCounts = ['total' => count($tickets), 'scheduled' => 0, 'ongoing' => 0, 'completed' => 0];
foreach ($tickets as $ticketSummaryRow) {
    $ticketStatus = (string) ($ticketSummaryRow['status'] ?? 'scheduled');
    if (isset($tripTicketCounts[$ticketStatus])) {
        $tripTicketCounts[$ticketStatus]++;
    }
}
?>
<section class="section page-section">
    <div class="trip-ticket-hero mb-4">
        <div class="trip-ticket-hero-copy">
            <div class="page-kicker">Transport operations</div>
            <h1 class="mb-1">Trip Ticket Desk</h1>
            <p class="mb-0">Coordinate vehicle trips, drivers, schedules, and fuel issuance from one workspace.</p>
        </div>
        <div class="trip-ticket-summary" aria-label="Trip ticket status summary">
            <div><strong><?php echo $tripTicketCounts['total']; ?></strong><span>All tickets</span></div>
            <div><strong><?php echo $tripTicketCounts['scheduled']; ?></strong><span>Scheduled</span></div>
            <div><strong><?php echo $tripTicketCounts['ongoing']; ?></strong><span>Ongoing</span></div>
            <div><strong><?php echo $tripTicketCounts['completed']; ?></strong><span>Completed</span></div>
        </div>
        <div class="trip-ticket-actions">
            <div class="dropdown">
                <button class="btn btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false"><i class="bi bi-grid me-1"></i>Tools &amp; reports</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/monthly_report.php'); ?>"><i class="bi bi-file-earmark-bar-graph me-2"></i>Monthly Report</a></li>
                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/fuel_consumption_report.php'); ?>"><i class="bi bi-fuel-pump me-2"></i>Fuel Report</a></li>
                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/schedules.php'); ?>"><i class="bi bi-calendar3 me-2"></i>Schedule Calendar</a></li>
                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/vehicles.php'); ?>"><i class="bi bi-truck-front me-2"></i>Vehicles</a></li>
                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/fuel_ris.php'); ?>"><i class="bi bi-journal-plus me-2"></i>Fuel RIS Encoding</a></li>
                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/fuel_ris_report.php'); ?>"><i class="bi bi-graph-up-arrow me-2"></i>Fuel Consolidated</a></li>
                </ul>
            </div>
            <a href="<?php echo base_url('modules/trip_tickets/create.php'); ?>" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i>New Trip Ticket</a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo h($flash['type'] === 'error' ? 'danger' : $flash['type']); ?>">
            <?php echo h($flash['message']); ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?php echo h($error); ?></div>
    <?php endforeach; ?>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive mobile-table-frame">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th scope="col" data-sort="no">Trip Ticket No. <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" data-sort="ris">RIS No. <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" data-sort="dates">Travel Dates <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" data-sort="vehicle">Vehicle <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" data-sort="driver">Driver <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" data-sort="dest">Destination <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" data-sort="status">Status <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th scope="col" class="text-end">Passengers</th>
                            <th scope="col" class="text-end">Distance</th>
                            <th scope="col" class="text-end">Fuel (L)</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$tickets): ?>
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">No trip tickets found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($tickets as $ticket): ?>
                                <tr>
                                    <td><?php echo h($ticket['trip_ticket_no']); ?></td>
                                    <td><?php echo h($ticket['ris_no']); ?></td>
                                    <td>
                                        <div><?php echo h(format_date($ticket['departure_date'])); ?></div>
                                        <?php if (!empty($ticket['return_date'])): ?>
                                            <small class="text-muted d-block">to <?php echo h(format_date($ticket['return_date'])); ?></small>
                                        <?php endif; ?>
                                        <small class="text-muted"><?php echo h(date('g:i A', strtotime((string) $ticket['departure_time']))); ?></small>
                                    </td>
                                    <td>
                                        <div><?php echo h($ticket['vehicle_plate_no']); ?></div>
                                        <small class="text-muted"><?php echo h($ticket['vehicle_name']); ?></small>
                                    </td>
                                    <td><?php echo h($ticket['driver_name']); ?></td>
                                    <td><?php echo h($ticket['destination']); ?></td>
                                    <td>
                                        <span class="badge <?php echo ($ticket['status'] ?? 'scheduled') === 'completed' ? 'text-bg-success' : (($ticket['status'] ?? 'scheduled') === 'ongoing' ? 'text-bg-warning' : 'text-bg-secondary'); ?>">
                                            <?php echo h(ucfirst((string) ($ticket['status'] ?? 'scheduled'))); ?>
                                        </span>
                                    </td>
                                    <td class="text-end"><?php echo number_format((float) ($ticket['passenger_count'] ?? 0), 0); ?></td>
                                    <td class="text-end"><?php echo $ticket['distance_traveled'] !== null ? number_format((float) $ticket['distance_traveled'], 2) : '-'; ?></td>
                                    <td class="text-end"><?php echo number_format((float) $ticket['liters_requested'], 2); ?></td>
                                    <td class="text-end">
                                        <div class="dropdown">
                                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false">Actions</button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/view.php?id=' . (int) $ticket['id']); ?>">View</a></li>
                                                <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/create.php?id=' . (int) $ticket['id']); ?>">Edit</a></li>
                                                <li><a class="dropdown-item text-success" href="<?php echo base_url('modules/trip_tickets/complete.php?id=' . (int) $ticket['id']); ?>">Complete Trip</a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/print.php?id=' . (int) $ticket['id']); ?>" target="_blank">Print Trip Ticket</a></li>
                                                <?php if ((float) $ticket['liters_requested'] > 0 && trim((string) $ticket['ris_no']) !== ''): ?>
                                                    <li><a class="dropdown-item" href="<?php echo base_url('modules/trip_tickets/print.php?part=ris&id=' . (int) $ticket['id']); ?>" target="_blank">Print Fuel RIS</a></li>
                                                <?php endif; ?>
                                                <?php if ($isAdministrator): ?>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <form method="post" action="<?php echo base_url('modules/trip_tickets/create.php'); ?>" onsubmit="return confirm('Delete this trip ticket? This cannot be undone.');">
                                                            <input type="hidden" name="_csrf" value="<?php echo h(csrf_token()); ?>">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="id" value="<?php echo (int) $ticket['id']; ?>">
                                                            <button type="submit" class="dropdown-item text-danger">Delete</button>
                                                        </form>
                                                    </li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
