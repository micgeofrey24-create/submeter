<?php

session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: both.php");
    exit();
}
// ==========================================
// SECURITY: Logged-in users only
// ==========================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Redirect anyone not logged in back to both.php
if (!isset($_SESSION['user_id'])) {
    header("Location: both.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Portal | Smart Water Metering</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #004a99;
            --accent-yellow: #ffcc00;
            --accent-green: #28a745;
            --dark-bg: #1a1a1a;
            --light-bg: #f4f7f6;
            --border-color: #dee2e6;
            --text-gray: #666;
        }

        body { margin: 0; padding: 0; font-family: 'Segoe UI', Arial, sans-serif; background-color: var(--light-bg); color: #333; }

        .system-banner {
            background: linear-gradient(135deg,
                var(--accent-green) 0%, var(--accent-green) 30%,
                var(--accent-yellow) 30%, var(--accent-yellow) 35%,
                var(--dark-bg) 35%, var(--dark-bg) 65%,
                var(--accent-yellow) 65%, var(--accent-yellow) 70%,
                #007bff 70%);
            color: white;
            text-align: center;
            padding: 25px 0;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .system-banner h1 { margin: 0; font-size: 22px; text-transform: uppercase; letter-spacing: 2px; }
        .system-banner p  { margin: 5px 0 0; font-size: 0.9rem; font-weight: 300; }

        .user-banner {
            background: var(--accent-green);
            color: #fff;
            text-align: center;
            padding: 8px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .nav-container {
            background: white;
            padding: 12px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border-color);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .nav-left { display: flex; gap: 10px; }

        .nav-btn {
            padding: 8px 18px;
            border: 1px solid var(--border-color);
            background: white;
            cursor: pointer;
            border-radius: 4px;
            font-weight: 700;
            color: #555;
            text-transform: uppercase;
            font-size: 11px;
            text-decoration: none;
            transition: all 0.2s;
            display: inline-block;
        }
        .nav-btn:hover:not(.active), .nav-btn.active { background-color: var(--primary-blue); color: white; border-color: var(--primary-blue); }
        .logout-btn { color: #dc3545; border-color: #dc3545; }
        .logout-btn:hover { background-color: #dc3545 !important; border-color: #dc3545 !important; color: white !important; }

        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }
        .page-section { display: none; }
        .page-section.active { display: block; }

        .card { background: white; border-radius: 8px; padding: 25px; border: 1px solid var(--border-color); box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-title { font-weight: 800; font-size: 0.9rem; text-transform: uppercase; color: var(--primary-blue); margin-bottom: 20px; border-bottom: 2px solid #f1f1f1; padding-bottom: 10px; display: flex; justify-content: space-between; }

        .summary-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1px; background-color: var(--border-color); border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden; margin-bottom: 30px; }
        .stat-card { background: white; padding: 30px 10px; text-align: center; }
        .stat-value { font-size: 2rem; color: var(--primary-blue); font-weight: 800; }

        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 12px; border-bottom: 2px solid var(--primary-blue); color: var(--primary-blue); font-size: 14px; }
        td { padding: 12px; border-bottom: 1px solid #eee; font-size: 0.95rem; }

        @media (max-width: 992px) { .summary-grid { grid-template-columns: 1fr; } .nav-container { flex-direction: column; gap: 10px; } }
        @media print { .nav-container, .system-banner, .user-banner { display: none; } .card { box-shadow: none; border: 1px solid #000; } }
    </style>
</head>
<body>

    <header class="system-banner">
        <h1>Smart Water Sub-metering System</h1>
        <p>Billing accordingly</p>
    </header>

    <div class="user-banner">
        <i class="fas fa-user-circle"></i>
        Resident Portal &nbsp;|&nbsp; Welcome, <strong><?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . ($_SESSION['last_name'] ?? '')); ?></strong>
    </div>

    <nav class="nav-container">
        <div class="nav-left">
            <button class="nav-btn active" onclick="showPage('dashboard')">Dashboard</button>
            <button class="nav-btn" onclick="showPage('analytics')">Analytics</button>
            <button class="nav-btn" onclick="showPage('bills')">Bills</button>
            <button class="nav-btn" onclick="showPage('reports')">Reports</button>
        </div>
        <div class="nav-right">
            <a href="both.php?action=logout" class="nav-btn logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </nav>

    <div class="container">

        <!-- DASHBOARD PAGE -->
        <section id="dashboard" class="page-section active">
            <div class="card">
                <p style="margin:0; font-weight: 700; color: #888; text-transform: uppercase; font-size: 0.7rem;">Resident Portal</p>
                <h2 style="color: var(--primary-blue); margin: 5px 0;">
                    <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . ($_SESSION['last_name'] ?? '')); ?>
                </h2>
                <p style="color: #666; font-size: 0.9rem;">Unit: <strong>Apt 104</strong> | Meter ID: <strong>SM-TZ-004</strong></p>
            </div>

            <div class="summary-grid">
                <div class="stat-card">
                    <div style="font-size: 0.75rem; font-weight: 700; color: #888;">MONTH USAGE</div>
                    <div class="stat-value">38.5 <span style="font-size: 1rem;">m³</span></div>
                </div>
                <div class="stat-card">
                    <div style="font-size: 0.75rem; font-weight: 700; color: #888;">CURRENT BILL</div>
                    <div class="stat-value"><span style="font-size: 1rem;">TZS</span> 98,800</div>
                </div>
                <div class="stat-card">
                    <div style="font-size: 0.75rem; font-weight: 700; color: #888;">STATUS</div>
                    <div class="stat-value" style="color: var(--accent-green);">ACTIVE</div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
                <div class="card">
                    <div class="card-title">Recent Activity</div>
                    <table>
                        <tr><td>February 2026 Bill</td><td style="text-align: right;"><strong>85,000 TZS</strong></td></tr>
                        <tr><td>January 2026 Bill</td><td style="text-align: right;"><strong>92,400 TZS</strong></td></tr>
                    </table>
                </div>
                <div class="card" style="text-align: center; background: #f0f7ff;">
                    <div class="card-title">Technical Support</div>
                    <p style="font-size: 0.85rem;">Need help with your meter?</p>
                    <h3 style="color: var(--primary-blue); margin: 10px 0;">+255 755 143803</h3>
                    <a href="tel:+255755143803" class="nav-btn" style="display: block; background: var(--accent-green); color: white; border: none;">Call Now</a>
                </div>
            </div>
        </section>

        <!-- ANALYTICS PAGE -->
        <section id="analytics" class="page-section">
            <div class="card">
                <div class="card-title">
                    <span>Consumption Pattern</span>
                    <span style="font-size: 0.7rem; color: #999;">Hourly flow rate</span>
                </div>
                <div style="height: 350px;">
                    <canvas id="usageChart"></canvas>
                </div>
            </div>
        </section>

        <!-- BILLS PAGE -->
        <section id="bills" class="page-section">
            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                    <div>
                        <h3 style="color: var(--primary-blue); text-transform: uppercase;">Bill To:</h3>
                        <p>
                            <strong>
                                <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . ($_SESSION['last_name'] ?? '')); ?>
                            </strong><br>
                            Meter: SM-TZ-004
                        </p>
                    </div>
                    <div style="text-align: right;">
                        <h2 style="margin: 0; color: #444;">INVOICE</h2>
                        <p>INV-2026-004<br>Date: March 24, 2026</p>
                    </div>
                </div>
                <table>
                    <thead>
                        <tr><th>Description</th><th>Usage</th><th style="text-align: right;">Amount (TZS)</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Water Consumption</td><td>38.5 m³</td><td style="text-align: right;">96,800</td></tr>
                        <tr><td>Maintenance Fee</td><td>Fixed</td><td style="text-align: right;">2,000</td></tr>
                        <tr style="background: var(--primary-blue); color: white;">
                            <td colspan="2"><strong>TOTAL DUE</strong></td>
                            <td style="text-align: right;"><strong>98,800 TZS</strong></td>
                        </tr>
                    </tbody>
                </table>
                <button class="nav-btn" style="margin-top: 20px;" onclick="window.print()">Download PDF</button>
            </div>
        </section>

        <!-- REPORTS PAGE -->
        <section id="reports" class="page-section">
            <div class="card">
                <div class="card-title">Historical Consumption Report</div>
                <table>
                    <thead>
                        <tr><th>Month</th><th>Reading (m³)</th><th>Cost (TZS)</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Feb 2026</td><td>32.1</td><td>85,000</td><td style="color: var(--accent-green);">Paid</td></tr>
                        <tr><td>Jan 2026</td><td>35.4</td><td>92,400</td><td style="color: var(--accent-green);">Paid</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

    </div>

    <script>
        function showPage(pageId) {
            document.querySelectorAll('.page-section').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('active'));
            document.getElementById(pageId).classList.add('active');
            event.currentTarget.classList.add('active');
            if (pageId === 'analytics') renderChart();
        }

        let myChart = null;
        function renderChart() {
            const ctx = document.getElementById('usageChart').getContext('2d');
            if (myChart) myChart.destroy();
            myChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00', '23:59'],
                    datasets: [{
                        label: 'Usage (m³)',
                        data: [0.2, 0.1, 1.5, 0.8, 0.9, 2.4, 0.5],
                        borderColor: '#004a99',
                        backgroundColor: 'rgba(0, 74, 153, 0.05)',
                        fill: true, tension: 0.4
                    }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }
    </script>
</body>
</html>