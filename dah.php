<?php
// ==========================================
// SECURITY: Admin-only access guard
// ==========================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Redirect non-admins back to both.php
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? 'user') !== 'admin') {
    header("Location: both.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Smart Water Sub-metering System</title>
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
            --danger-red: #dc3545;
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
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .system-banner h1 { margin: 0; font-size: 22px; text-transform: uppercase; letter-spacing: 2px; text-shadow: 1px 1px 4px rgba(0,0,0,0.4); }
        .system-banner p  { margin: 5px 0 0; font-weight: 300; font-size: 0.9rem; text-shadow: 1px 1px 3px rgba(0,0,0,0.4); }

        .admin-banner {
            background: var(--primary-blue);
            color: #fff;
            text-align: center;
            padding: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .nav-container {
            background: white;
            padding: 15px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border-color);
        }

        .nav-left-group { display: flex; align-items: center; gap: 15px; }
        .nav-links { display: flex; gap: 10px; }

        .nav-btn {
            padding: 8px 18px;
            border: 1px solid var(--border-color);
            background: white;
            cursor: pointer;
            border-radius: 4px;
            font-weight: 700;
            color: #555;
            text-transform: uppercase;
            font-size: 12px;
            text-decoration: none;
            transition: all 0.2s ease-in-out;
        }
        .nav-btn:hover:not(.active) { background-color: var(--primary-blue); color: white; border-color: var(--primary-blue); }
        .nav-btn.active { background-color: var(--primary-blue) !important; color: white !important; border-color: var(--primary-blue) !important; }

        .btn-logout { background-color: transparent; color: var(--danger-red); border: 1px solid var(--danger-red); }
        .btn-logout:hover { background-color: var(--danger-red) !important; color: white !important; border-color: var(--danger-red) !important; }

        .btn-back { background-color: transparent; color: var(--primary-blue); border: 1px solid var(--primary-blue); }
        .btn-back:hover { background-color: var(--primary-blue) !important; color: white !important; }

        .search-container { display: none; }
        .search-container.active-search { display: block; }
        .search-bar { padding: 8px 15px; border-radius: 4px; border: 1px solid var(--border-color); width: 250px; outline: none; }
        .search-bar:focus { border-color: var(--primary-blue); }

        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }

        .tab-content { display: none; }
        .tab-content.active-tab { display: block; }

        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1px; background-color: var(--border-color); border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden; margin-bottom: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .stat-card { background: white; padding: 40px 10px; text-align: center; }
        .stat-label { font-size: 0.8rem; color: var(--text-gray); margin-bottom: 10px; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; }
        .stat-value { font-size: 2.8rem; color: var(--primary-blue); font-weight: 800; }

        .main-content { display: grid; grid-template-columns: 2fr 1fr; gap: 25px; }

        .card { background: white; border-radius: 8px; padding: 30px; border: 1px solid var(--border-color); box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .card-title { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 1rem; text-transform: uppercase; margin-bottom: 25px; border-bottom: 2px solid var(--primary-blue); padding-bottom: 15px; color: var(--primary-blue); }
        .card-header { font-weight: 800; font-size: 1rem; text-transform: uppercase; color: var(--primary-blue); margin-bottom: 20px; border-bottom: 2px solid #f1f1f1; padding-bottom: 12px; display: flex; justify-content: space-between; align-items: center; }

        .tips-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .tip-box { background-color: #f0f7ff; border-left: 5px solid var(--primary-blue); padding: 20px; border-radius: 4px; }
        .step-circle { background: var(--primary-blue); color: white; width: 26px; height: 26px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: bold; margin-bottom: 12px; }

        .progress-bar-bg { background: #eee; height: 14px; border-radius: 10px; margin: 20px 0; }
        .progress-fill { background: var(--accent-green); height: 100%; border-radius: 10px; width: 69%; }

        .filters { display: flex; gap: 12px; margin-bottom: 25px; }
        select { padding: 10px 15px; border-radius: 5px; border: 1px solid var(--border-color); background: white; font-size: 0.85rem; font-weight: 600; color: #444; outline: none; cursor: pointer; }
        select:focus { border-color: var(--primary-blue); }

        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f8f9fa; padding: 15px; font-size: 0.8rem; color: #666; text-transform: uppercase; border-bottom: 2px solid #eee; }
        td { padding: 15px; border-bottom: 1px solid #eee; font-size: 0.95rem; }
        tr:hover { background-color: #fdfdfd; }

        .status-pill { padding: 5px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 800; background: #e7f4e8; color: var(--accent-green); text-transform: uppercase; }

        .usage-badge { background: #eef4ff; color: var(--primary-blue); padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 0.85rem; }
        .amount-text { color: var(--primary-blue); font-weight: 800; }

        .action-btn { padding: 6px 12px; border-radius: 4px; border: 1px solid var(--border-color); background: white; cursor: pointer; font-size: 0.75rem; font-weight: 700; transition: 0.2s; text-transform: uppercase; }
        .btn-details:hover { background: var(--primary-blue); color: white; border-color: var(--primary-blue); }
        .btn-notify:hover { background: var(--accent-green); color: white; border-color: var(--accent-green); }

        @media (max-width: 992px) { .stats-grid { grid-template-columns: 1fr; } .main-content { grid-template-columns: 1fr; } .tips-grid { grid-template-columns: 1fr; } }
        @media (max-width: 768px) { .nav-container { flex-direction: column; gap: 15px; align-items: flex-start; } .nav-left-group { flex-direction: column; width: 100%; align-items: flex-start; } .nav-links { flex-wrap: wrap; width: 100%; } .filters { flex-direction: column; } .search-bar { width: 100%; } table { display: block; overflow-x: auto; } }
    </style>
</head>
<body>

    <header class="system-banner">
        <h1>Smart Water Sub-metering System</h1>
        <p>Billing accordingly</p>
    </header>

    <div class="admin-banner">
        <i class="fas fa-user-shield"></i>
        Administrator Panel &nbsp;|&nbsp; Logged in as: <strong><?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?></strong>
    </div>

    <nav class="nav-container">
        <div class="nav-left-group">
            <div class="nav-links">
                <button class="nav-btn active" onclick="switchTab('dashboard')">Dashboard</button>
                <button class="nav-btn" onclick="switchTab('analytics')">Analytics</button>
                <button class="nav-btn" onclick="switchTab('bills')">Bills</button>
                <button class="nav-btn" onclick="switchTab('reports')">Reports</button>
            </div>
            <div class="search-container" id="billingSearchWrapper">
                <input type="text" class="search-bar" id="billSearch" placeholder="Search Resident Name..." oninput="filterBills(this.value)">
            </div>
        </div>
        <div style="display:flex; gap:10px;">
            <a href="both.php#manage_users" class="nav-btn btn-back"><i class="fas fa-cog"></i> Manage Users</a>
            <a href="both.php?action=logout" class="nav-btn btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </nav>

    <div class="container">

        <!-- DASHBOARD TAB -->
        <div id="dashboard" class="tab-content active-tab">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label"><i class="fas fa-faucet"></i> Total Usage (m³)</div>
                    <div class="stat-value">1,240</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label"><i class="fas fa-microchip"></i> Active Meters</div>
                    <div class="stat-value">48</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label"><i class="fas fa-user-shield"></i> Supporters</div>
                    <div class="stat-value">12</div>
                </div>
            </div>

            <div class="main-content">
                <div class="card">
                    <div class="card-title"><i class="fas fa-lightbulb"></i> System Efficiency Guide</div>
                    <div class="tips-grid">
                        <div class="tip-box">
                            <div class="step-circle">1</div>
                            <strong style="display:block; margin-bottom:8px;">Leak Detection</strong>
                            <p style="font-size:0.85rem; color:#555; line-height:1.6;">Use the analytics tools to monitor night-flow patterns across all sub-units.</p>
                        </div>
                        <div class="tip-box">
                            <div class="step-circle">2</div>
                            <strong style="display:block; margin-bottom:8px;">Staff Support</strong>
                            <p style="font-size:0.85rem; color:#555; line-height:1.6;">Our 12 active supporters are available 24/7 for hardware maintenance and calibration.</p>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-title"><i class="fas fa-signal"></i> System Status</div>
                    <h2 style="color:var(--accent-green); margin:10px 0; font-size: 1.8rem; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-check-circle"></i> Online
                    </h2>
                    <div class="progress-bar-bg">
                        <div class="progress-fill"></div>
                    </div>
                    <p style="font-size:0.85rem; color:var(--text-gray); line-height:1.5;">Connectivity: <strong>69%</strong></p>
                </div>
            </div>
        </div>

        <!-- ANALYTICS TAB -->
        <div id="analytics" class="tab-content">
            <div class="filters">
                <select id="timeRange">
                    <option>Filter: Last 7 Days</option>
                    <option>Filter: Last 30 Days</option>
                    <option>Filter: Current Month</option>
                </select>
                <select>
                    <option>View: All Metering Blocks</option>
                    <option>Block A (Residential)</option>
                    <option>Block B (Commercial)</option>
                </select>
            </div>
            <div class="card">
                <div class="card-header">
                    <span><i class="fas fa-chart-line"></i> Consumption Trend</span>
                    <span style="font-size: 0.75rem; color: #888; font-weight: 400;">Data in Cubic Meters (m³)</span>
                </div>
                <div style="height: 400px; position: relative;">
                    <canvas id="lineChart"></canvas>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><span><i class="fas fa-microchip"></i> Meter Performance Summary</span></div>
                <table>
                    <thead>
                        <tr><th>Meter ID</th><th>Location</th><th>Avg. Daily Flow</th><th>Total (Month)</th><th>Status</th></tr>
                    </thead>
                    <tbody id="tableBody"></tbody>
                </table>
            </div>
        </div>

        <!-- BILLS TAB -->
        <div id="bills" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fas fa-file-invoice-dollar"></i> Billing Period: March 2026</div>
                </div>
                <table>
                    <thead>
                        <tr><th>Resident Name</th><th>Unit No.</th><th>Water Usage</th><th>Amount Due (TZS)</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="billTable"></tbody>
                </table>
            </div>
        </div>

        <!-- REPORTS TAB -->
        <div id="reports" class="tab-content">
            <div class="card">
                <div class="card-title"><i class="fas fa-file-alt"></i> System Reports</div>
                <p style="color: var(--text-gray); font-size: 0.95rem;">System reports section — coming soon.</p>
            </div>
        </div>

    </div>

    <script>
        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active-tab'));
            document.querySelectorAll('.nav-links .nav-btn').forEach(b => b.classList.remove('active'));
            document.getElementById(tabId).classList.add('active-tab');
            const activeBtn = Array.from(document.querySelectorAll('.nav-links .nav-btn')).find(b => b.textContent.trim().toLowerCase() === tabId);
            if (activeBtn) activeBtn.classList.add('active');
            const searchWrapper = document.getElementById('billingSearchWrapper');
            tabId === 'bills' ? searchWrapper.classList.add('active-search') : searchWrapper.classList.remove('active-search');
        }

        // Chart
        const ctx = document.getElementById('lineChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'System Consumption (m³)',
                    data: [120, 145, 132, 168, 150, 110, 95],
                    borderColor: '#004a99',
                    backgroundColor: 'rgba(0, 74, 153, 0.1)',
                    borderWidth: 3, fill: true, tension: 0.4,
                    pointRadius: 5, pointBackgroundColor: '#004a99',
                    pointBorderColor: '#fff', pointHoverRadius: 8
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#f0f0f0' } }, x: { grid: { display: false } } } }
        });

        // Meter table
        const meters = [
            { id: 'SM-TZ-001', loc: 'Block A - Ground Floor', avg: '4.2 m³', total: '126 m³', status: 'Healthy' },
            { id: 'SM-TZ-002', loc: 'Block A - Level 1',     avg: '3.8 m³', total: '114 m³', status: 'Healthy' },
            { id: 'SM-TZ-003', loc: 'Commercial Wing - 01',  avg: '12.5 m³', total: '375 m³', status: 'Healthy' },
            { id: 'SM-TZ-004', loc: 'Garden Irrigation',     avg: '8.1 m³', total: '243 m³', status: 'Healthy' }
        ];
        const tableBody = document.getElementById('tableBody');
        meters.forEach(m => {
            tableBody.innerHTML += `<tr><td><strong>${m.id}</strong></td><td>${m.loc}</td><td>${m.avg}</td><td style="color:var(--primary-blue);font-weight:700;">${m.total}</td><td><span class="status-pill">${m.status}</span></td></tr>`;
        });

        // Bills table with search
        const bills = [
            { name: "GEOFREY MICHAEL",  unit: "Apt 104", usage: "38.5", amount: "98,800" },
            { name: "JUMANNE KAPUYA",   unit: "Apt 101", usage: "22.0", amount: "57,200" },
            { name: "MARIAM CHALE",     unit: "Apt 205", usage: "15.2", amount: "39,520" },
            { name: "SAID MWINYI",      unit: "Apt 302", usage: "45.8", amount: "119,080" },
            { name: "HASSAN MWAKINYI",  unit: "Apt 108", usage: "10.0", amount: "26,000" }
        ];

        function renderBills(data) {
            const billTable = document.getElementById('billTable');
            billTable.innerHTML = '';
            data.forEach(bill => {
                billTable.innerHTML += `<tr>
                    <td><strong>${bill.name}</strong></td>
                    <td>${bill.unit}</td>
                    <td><span class="usage-badge">${bill.usage} m³</span></td>
                    <td><span class="amount-text">${bill.amount}</span></td>
                    <td>
                        <button class="action-btn btn-details"><i class="fas fa-eye"></i> Details</button>
                        <button class="action-btn btn-notify"><i class="fas fa-paper-plane"></i> Notify</button>
                    </td>
                </tr>`;
            });
        }

        function filterBills(query) {
            const filtered = bills.filter(b => b.name.toLowerCase().includes(query.toLowerCase()));
            renderBills(filtered);
        }

        renderBills(bills);
    </script>
</body>
</html>