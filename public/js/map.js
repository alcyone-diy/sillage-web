document.addEventListener('DOMContentLoaded', () => {
    if (typeof window.TRIP_DATA === 'undefined' || window.TRIP_DATA.length === 0) {
        return;
    }

    const map = L.map('map');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        className: 'map-tiles'
    }).addTo(map);

    let mapPolylines = [];
    let speedChartInstance = null;
    let currentGpsPoint = null;
    let pendingMapPoint = null;
    let lastActiveChartElement = null;
    let activeDatasetsMap = {};
    let gpsFormat = 'ddm';
    try {
        const savedFmt = localStorage.getItem('sillage_gps_format');
        if (savedFmt === 'dd' || savedFmt === 'ddm') {
            gpsFormat = savedFmt;
        }
    } catch (e) {
        // Ignore storage errors (e.g. private mode)
    }

    const gpsCoordsEl = document.getElementById('gpsCoordsValue');
    const gpsTelemetryMetaEl = document.getElementById('gpsTelemetryMeta');
    const gpsDayDotEl = document.getElementById('gpsDayDot');
    const gpsDayLabelEl = document.getElementById('gpsDayLabel');
    const gpsTimeSpeedEl = document.getElementById('gpsTimeSpeed');
    const gpsCopyBtn = document.getElementById('gpsCopyBtn');
    const gpsFormatBtns = document.querySelectorAll('.gps-format-btn');
    let copyResetTimeout = null;

    function toDDM(value, posDir, negDir, degPad) {
        const dir = value >= 0 ? posDir : negDir;
        const abs = Math.abs(value);
        let deg = Math.floor(abs);
        let min = (abs - deg) * 60;
        if (min >= 59.9995) {
            deg += 1;
            min = 0;
        }
        const degStr = String(deg).padStart(degPad, '0');
        const minStr = min.toFixed(3).padStart(6, '0');
        return `${degStr}° ${minStr}' ${dir}`;
    }

    function formatCoordinates(lat, lon, format) {
        if (format === 'dd') {
            return `${lat.toFixed(5)}, ${lon.toFixed(5)}`;
        }
        return `${toDDM(lat, 'N', 'S', 2)}, ${toDDM(lon, 'E', 'W', 3)}`;
    }

    function updateGpsBar(point) {
        if (!gpsCoordsEl) return;

        const hasCoords = point
            && point.lat !== null && point.lat !== undefined && point.lat !== ''
            && point.lon !== null && point.lon !== undefined && point.lon !== ''
            && Number.isFinite(Number(point.lat)) && Number.isFinite(Number(point.lon));

        if (hasCoords) {
            const lat = Number(point.lat);
            const lon = Number(point.lon);
            gpsCoordsEl.textContent = formatCoordinates(lat, lon, gpsFormat);
            gpsCoordsEl.classList.remove('is-placeholder');
            if (gpsCopyBtn) gpsCopyBtn.disabled = false;

            if (gpsTelemetryMetaEl) {
                const info = point.datasetKey ? activeDatasetsMap[point.datasetKey] : null;
                if (gpsDayDotEl) {
                    if (info && info.color) {
                        gpsDayDotEl.style.backgroundColor = `rgb(${info.color})`;
                        gpsDayDotEl.hidden = false;
                    } else {
                        gpsDayDotEl.hidden = true;
                    }
                }
                if (gpsDayLabelEl) {
                    gpsDayLabelEl.textContent = (info && info.label) ? info.label : '';
                }

                const parts = [];
                if (point.t) {
                    const d = new Date(point.t);
                    if (!isNaN(d.getTime())) {
                        parts.push(d.toLocaleTimeString(document.documentElement.lang || 'en-US', { hour: '2-digit', minute: '2-digit' }));
                    }
                }
                if (point.v !== undefined && point.v !== null && !isNaN(Number(point.v))) {
                    parts.push(`${Number(point.v).toFixed(1)} ${window.TRIP_LANG.speedUnit || 'kts'}`);
                }
                if (gpsTimeSpeedEl) {
                    const prefix = (info && info.label && parts.length > 0) ? '· ' : '';
                    gpsTimeSpeedEl.textContent = prefix + parts.join(' · ');
                }
                gpsTelemetryMetaEl.classList.toggle('is-empty', !(info && info.label) && parts.length === 0);
            }
        } else {
            gpsCoordsEl.textContent = window.TRIP_LANG.gpsPlaceholder || 'Hover or tap the track or chart';
            gpsCoordsEl.classList.add('is-placeholder');
            if (gpsCopyBtn) gpsCopyBtn.disabled = true;
            if (gpsTelemetryMetaEl) gpsTelemetryMetaEl.classList.add('is-empty');
            if (gpsDayDotEl) gpsDayDotEl.hidden = true;
            if (gpsDayLabelEl) gpsDayLabelEl.textContent = '';
            if (gpsTimeSpeedEl) gpsTimeSpeedEl.textContent = '';
        }
    }

    function syncFormatButtons() {
        gpsFormatBtns.forEach(btn => {
            const isActive = btn.dataset.format === gpsFormat;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    gpsFormatBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const fmt = btn.dataset.format;
            if (fmt !== 'ddm' && fmt !== 'dd') return;
            gpsFormat = fmt;
            try {
                localStorage.setItem('sillage_gps_format', gpsFormat);
            } catch (e) {
                // Ignore storage errors
            }
            syncFormatButtons();
            updateGpsBar(currentGpsPoint);
        });
    });
    syncFormatButtons();

    if (gpsCopyBtn) {
        gpsCopyBtn.addEventListener('click', () => {
            if (!currentGpsPoint || !gpsCoordsEl || gpsCoordsEl.classList.contains('is-placeholder')) {
                return;
            }
            const textToCopy = gpsCoordsEl.textContent.trim();

            const showCopiedFeedback = () => {
                gpsCopyBtn.classList.add('is-copied');
                gpsCopyBtn.title = window.TRIP_LANG.copied || 'Copied!';
                if (copyResetTimeout) clearTimeout(copyResetTimeout);
                copyResetTimeout = setTimeout(() => {
                    gpsCopyBtn.classList.remove('is-copied');
                    gpsCopyBtn.title = window.TRIP_LANG.copy || 'Copy';
                }, 1800);
            };

            const fallbackCopy = (text) => {
                const textArea = document.createElement('textarea');
                textArea.value = text;
                textArea.style.position = 'fixed';
                textArea.style.top = '0';
                textArea.style.left = '0';
                textArea.style.opacity = '0';
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                try {
                    document.execCommand('copy');
                    showCopiedFeedback();
                } catch (err) {
                    // Ignore
                }
                document.body.removeChild(textArea);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(textToCopy)
                    .then(showCopiedFeedback)
                    .catch(() => fallbackCopy(textToCopy));
            } else {
                fallbackCopy(textToCopy);
            }
        });
    }

    function showHoverMarker(lat, lon) {
        if (!window.hoverMarker) {
            window.hoverMarker = L.circleMarker([lat, lon], {
                radius: 6,
                color: '#fff',
                fillColor: '#ef4444',
                fillOpacity: 1,
                weight: 2,
                interactive: false
            }).addTo(map);
        } else {
            window.hoverMarker.setLatLng([lat, lon]);
            if (!map.hasLayer(window.hoverMarker)) {
                window.hoverMarker.addTo(map);
            }
        }
    }
    
    // Palette for different steps
    const palette = [
        '14, 165, 233',   // blue
        '16, 185, 129',   // green
        '245, 158, 11',   // amber
        '236, 72, 153',   // pink
        '139, 92, 246',   // purple
        '239, 68, 68',    // red
        '6, 182, 212',    // cyan
        '132, 204, 22'    // lime
    ];

    // Group tracks by Day
    const tracksByDay = {};
    window.TRIP_DATA.forEach(trackInfo => {
        const startTime = trackInfo.stats.start_time;
        if (!startTime) return;
        const isoDate = startTime.split(' ')[0];
        if (!tracksByDay[isoDate]) {
            tracksByDay[isoDate] = [];
        }
        tracksByDay[isoDate].push(trackInfo);
    });

    const days = Object.keys(tracksByDay).sort();

    function renderView(dayKey) {
        // Clear existing map layers
        mapPolylines.forEach(layer => map.removeLayer(layer));
        mapPolylines = [];

        if (window.hoverMarker && map.hasLayer(window.hoverMarker)) {
            map.removeLayer(window.hoverMarker);
            window.hoverMarker = null;
        }
        currentGpsPoint = null;
        lastActiveChartElement = null;
        updateGpsBar(null);

        let stats = { distance: 0, duration: 0, maxSpeed: 0 };
        let tracksToRender = [];
        let datasetsMap = {};
        activeDatasetsMap = datasetsMap;

        if (dayKey === 'all') {
            days.forEach((dKey, idx) => {
                const color = palette[idx % palette.length];
                datasetsMap[dKey] = { label: `${window.TRIP_LANG.day || 'Day'} ${idx+1}`, color };
                tracksByDay[dKey].forEach(trackInfo => {
                    tracksToRender.push({ trackInfo, color, datasetKey: dKey });
                });
            });
        } else {
            const idx = days.indexOf(dayKey);
            const color = palette[idx % palette.length] || palette[0];
            datasetsMap[dayKey] = { label: `${window.TRIP_LANG.day || 'Day'} ${idx+1}`, color };
            (tracksByDay[dayKey] || []).forEach(trackInfo => {
                tracksToRender.push({ trackInfo, color, datasetKey: dayKey });
            });
        }

        let allSpeedPoints = [];
        let allMapPoints = [];
        let datasetsArrayPoints = {};
        let datasetKeys = [];

        function syncFromMapLatLng(datasetKey, latlng) {
            const points = datasetsArrayPoints[datasetKey];
            if (!points || points.length === 0) return;

            const cosLat = Math.cos(latlng.lat * Math.PI / 180);
            let bestDist = Infinity;
            let bestPoint = null;
            let bestIdx = -1;

            for (let i = 0; i < points.length; i++) {
                const p = points[i];
                if (!p || p.lat === undefined || p.lon === undefined || p.lat === null || p.lon === null) continue;
                const dLat = Number(p.lat) - latlng.lat;
                const dLon = (Number(p.lon) - latlng.lng) * cosLat;
                const dist = dLat * dLat + dLon * dLon;
                if (dist < bestDist) {
                    bestDist = dist;
                    bestPoint = p;
                    bestIdx = i;
                }
            }

            if (bestPoint) {
                currentGpsPoint = bestPoint;
                showHoverMarker(Number(bestPoint.lat), Number(bestPoint.lon));
                updateGpsBar(bestPoint);

                const datasetIndex = datasetKeys.indexOf(datasetKey);
                if (speedChartInstance && datasetIndex !== -1 && bestIdx !== -1) {
                    lastActiveChartElement = { datasetIndex: datasetIndex, index: bestIdx };
                    speedChartInstance.setActiveElements([lastActiveChartElement]);
                    speedChartInstance.update('none');
                }
            }
        }

        tracksToRender.forEach(item => {
            const data = item.trackInfo.data;
            const tStats = item.trackInfo.stats;

            if (data && data.map_points) {
                const latlngs = data.map_points.map(p => [p[0], p[1]]);
                allMapPoints = allMapPoints.concat(latlngs);
                
                const pline = L.polyline(latlngs, {
                    color: `rgb(${item.color})`,
                    weight: 4,
                    opacity: 0.8,
                    interactive: false
                }).addTo(map);

                // Wider invisible hit target for easier mouse hover & mobile tap
                const hitLine = L.polyline(latlngs, {
                    color: `rgb(${item.color})`,
                    weight: 18,
                    opacity: 0
                }).addTo(map);

                const canHover = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
                const dayIndex = days.indexOf(item.datasetKey);
                if (canHover) {
                    hitLine.bindTooltip(`<strong>${window.TRIP_LANG.day || 'Day'} ${dayIndex + 1}</strong>`, { sticky: true });
                }
                
                hitLine.on('click', (e) => {
                    pline.setStyle({ weight: 4, opacity: 0.8 });
                    if (dayKey === 'all' && days.length > 1) {
                        pendingMapPoint = { datasetKey: item.datasetKey, latlng: e.latlng };
                        const el = document.getElementById(`step-li-${item.datasetKey}`);
                        if (el) {
                            el.click();
                            return;
                        }
                        pendingMapPoint = null;
                    }
                    syncFromMapLatLng(item.datasetKey, e.latlng);
                });

                if (canHover) {
                    hitLine.on('mouseover', () => {
                        pline.setStyle({ weight: 7, opacity: 1 });
                    });

                    hitLine.on('mousemove', (e) => {
                        syncFromMapLatLng(item.datasetKey, e.latlng);
                    });
                    
                    hitLine.on('mouseout', () => {
                        pline.setStyle({ weight: 4, opacity: 0.8 });
                    });
                }

                mapPolylines.push(pline, hitLine);
            }

            if (data && data.speed_points) {
                data.speed_points.forEach((p, index) => {
                    let lat = p.lat;
                    let lon = p.lon;
                    if (lat === undefined || lat === null || lon === undefined || lon === null) {
                        // Fallback for old tracks: estimate from map_points (ratio 10:1)
                        if (data.map_points) {
                            const mapIdx = Math.min(index * 10, data.map_points.length - 1);
                            if (data.map_points[mapIdx]) {
                                lat = data.map_points[mapIdx][0];
                                lon = data.map_points[mapIdx][1];
                            }
                        }
                    }
                    allSpeedPoints.push({ t: p.t, v: p.v, lat: lat, lon: lon, datasetKey: item.datasetKey });
                });
            }

            stats.distance += parseFloat(tStats.distance_meters || 0);
            stats.duration += parseInt(tStats.duration_seconds || 0);
            const ms = parseFloat(tStats.max_speed_knots || 0);
            if (ms > stats.maxSpeed) {
                stats.maxSpeed = ms;
            }
        });

        if (allMapPoints.length > 0) {
            map.fitBounds(L.polyline(allMapPoints).getBounds(), { padding: [20, 20] });
        }

        // Render Stats
        const rawDistanceNm = stats.distance / 1852;
        const rawDurationHours = stats.duration / 3600;
        const distanceNm = rawDistanceNm.toFixed(1);
        const durationHours = rawDurationHours.toFixed(1);
        const avgSpeed = (rawDurationHours > 0) ? (rawDistanceNm / rawDurationHours).toFixed(1) : '0.0';
        
        document.getElementById('globalStats').innerHTML = `
            <div class="stat-box">
                <span class="stat-value">${distanceNm} ${window.TRIP_LANG.distanceUnit || 'NM'}</span>
                <span class="stat-label">${window.TRIP_LANG.distance || 'Distance'}</span>
            </div>
            <div class="stat-box">
                <span class="stat-value">${durationHours} ${window.TRIP_LANG.durationUnit || 'h'}</span>
                <span class="stat-label">${window.TRIP_LANG.duration || 'Duration'}</span>
            </div>
            <div class="stat-box">
                <span class="stat-value">${avgSpeed} ${window.TRIP_LANG.speedUnit || 'kts'}</span>
                <span class="stat-label">${window.TRIP_LANG.avgSpeed || 'Avg Speed'}</span>
            </div>
            <div class="stat-box">
                <span class="stat-value">${stats.maxSpeed.toFixed(1)} ${window.TRIP_LANG.speedUnit || 'kts'}</span>
                <span class="stat-label">${window.TRIP_LANG.maxSpeed || 'Max Speed'}</span>
            </div>
        `;

        // Render Chart
        if (speedChartInstance) {
            speedChartInstance.destroy();
            speedChartInstance = null;
        }

        allSpeedPoints.sort((a, b) => new Date(a.t) - new Date(b.t));

        let labels = [];
        let datasetsArrayData = {};
        datasetsArrayPoints = {};
        datasetKeys = Object.keys(datasetsMap);
        datasetKeys.forEach(k => {
            datasetsArrayData[k] = [];
            datasetsArrayPoints[k] = [];
        });

        let lastTime = null;

        allSpeedPoints.forEach(p => {
            const d = new Date(p.t);
            
            if (lastTime && (d.getTime() - lastTime > 30 * 60 * 1000)) {
                labels.push('...');
                Object.keys(datasetsMap).forEach(k => {
                    datasetsArrayData[k].push(null);
                    datasetsArrayPoints[k].push(null);
                });
            }
            lastTime = d.getTime();

            labels.push(d.toLocaleTimeString(document.documentElement.lang || 'en-US', {hour: '2-digit', minute:'2-digit'}));
            Object.keys(datasetsMap).forEach(k => {
                if (k === p.datasetKey) {
                    datasetsArrayData[k].push(p.v);
                    datasetsArrayPoints[k].push(p);
                } else {
                    datasetsArrayData[k].push(null);
                    datasetsArrayPoints[k].push(null);
                }
            });
        });

        const chartDatasets = Object.keys(datasetsMap).map(k => {
             const info = datasetsMap[k];
             return {
                 label: info.label,
                 data: datasetsArrayData[k],
                 borderColor: `rgb(${info.color})`,
                 backgroundColor: `rgba(${info.color}, 0.1)`,
                 borderWidth: 2,
                 fill: true,
                 tension: 0.4,
                 pointRadius: 0,
                 pointHitRadius: 10,
                 spanGaps: false
             };
        });

        if (allSpeedPoints.length > 0 && document.getElementById('speedChart')) {
            const ctx = document.getElementById('speedChart').getContext('2d');
            Chart.defaults.color = '#8b9bb4';
            Chart.defaults.font.family = 'Inter';
            
            const verticalCrosshairPlugin = {
                id: 'verticalCrosshair',
                afterDatasetsDraw(chart) {
                    const active = chart.getActiveElements();
                    const target = (active && active.length > 0) ? active[0] : lastActiveChartElement;
                    if (!target) return;

                    const meta = chart.getDatasetMeta(target.datasetIndex);
                    if (!meta || meta.hidden || !meta.data || !meta.data[target.index]) return;

                    const el = meta.data[target.index];
                    if (el.skip || !Number.isFinite(el.x) || !Number.isFinite(el.y)) return;

                    const { ctx, chartArea: { top, bottom } } = chart;
                    ctx.save();

                    // Vertical crosshair line
                    ctx.beginPath();
                    ctx.setLineDash([4, 3]);
                    ctx.lineWidth = 1.5;
                    ctx.strokeStyle = 'rgba(15, 23, 42, 0.28)';
                    ctx.moveTo(el.x, top);
                    ctx.lineTo(el.x, bottom);
                    ctx.stroke();

                    // Active point dot (matches red map marker)
                    ctx.setLineDash([]);
                    ctx.beginPath();
                    ctx.arc(el.x, el.y, 5, 0, Math.PI * 2);
                    ctx.fillStyle = '#ef4444';
                    ctx.fill();
                    ctx.lineWidth = 2;
                    ctx.strokeStyle = '#ffffff';
                    ctx.stroke();

                    ctx.restore();
                }
            };

            speedChartInstance = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: chartDatasets
                },
                plugins: [verticalCrosshairPlugin],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    onHover: (event, activeElements) => {
                        if (activeElements.length > 0) {
                            let foundPoint = null;
                            let foundActive = null;
                            for (let i = 0; i < activeElements.length; i++) {
                                const active = activeElements[i];
                                const datasetKey = datasetKeys[active.datasetIndex];
                                const point = datasetsArrayPoints[datasetKey][active.index];
                                if (point && point.lat !== undefined && point.lon !== undefined && point.lat !== null && point.lon !== null) {
                                    foundPoint = point;
                                    foundActive = { datasetIndex: active.datasetIndex, index: active.index };
                                    break;
                                }
                            }

                            if (foundPoint) {
                                const changed = !lastActiveChartElement
                                    || lastActiveChartElement.datasetIndex !== foundActive.datasetIndex
                                    || lastActiveChartElement.index !== foundActive.index;
                                currentGpsPoint = foundPoint;
                                lastActiveChartElement = foundActive;
                                showHoverMarker(Number(foundPoint.lat), Number(foundPoint.lon));
                                updateGpsBar(foundPoint);
                                if (changed && speedChartInstance) {
                                    speedChartInstance.draw();
                                }
                            }
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: false }
                    },
                    scales: {
                        x: {
                            grid: { display: false, drawBorder: false },
                            ticks: { maxTicksLimit: 8 }
                        },
                        y: {
                            grid: { color: 'rgba(255, 255, 255, 0.05)', drawBorder: false },
                            beginAtZero: true
                        }
                    }
                }
            });
        }

        if (pendingMapPoint) {
            const pt = pendingMapPoint;
            pendingMapPoint = null;
            if (pt.datasetKey === dayKey) {
                syncFromMapLatLng(pt.datasetKey, pt.latlng);
            }
        }
    }

    // Populate Sidebar Steps List
    const stepsList = document.getElementById('stepsList');
    if (stepsList) {
        stepsList.innerHTML = '';
        
        // Add "Overview" item
        const overviewLi = document.createElement('li');
        overviewLi.className = 'step-item active';
        overviewLi.style.cursor = 'pointer';
        overviewLi.innerHTML = `<strong>${window.TRIP_LANG.overview || 'Trip Overview'}</strong><br><small class="text-muted">${days.length} ${window.TRIP_LANG.days || 'Days'}</small>`;
        overviewLi.addEventListener('click', () => {
            document.querySelectorAll('.step-item').forEach(el => {
                el.classList.remove('active');
                if (el !== overviewLi) {
                    el.style.borderColor = 'var(--border-glass)';
                    if (el.dataset.origBorder) {
                        el.style.borderLeft = el.dataset.origBorder;
                    }
                }
            });
            overviewLi.classList.add('active');
            overviewLi.style.borderColor = '';
            renderView('all');
        });
        stepsList.appendChild(overviewLi);

        // Add Steps
        days.forEach((dayKey, index) => {
            const [y, m, d] = dayKey.split('-');
            const dateObj = new Date(y, m - 1, d);
            const formattedDate = dateObj.toLocaleDateString(document.documentElement.lang || 'en-US', { weekday: 'short', month: 'short', day: 'numeric' });
            
            const colorRgb = palette[index % palette.length];
            
            const li = document.createElement('li');
            li.id = `step-li-${dayKey}`;
            li.className = 'step-item';
            li.style.cursor = 'pointer';
            // Set a left border color to match the chart/map
            li.style.borderLeft = `4px solid rgb(${colorRgb})`;
            
            li.innerHTML = `<strong>${window.TRIP_LANG.day || 'Day'} ${index + 1}</strong><br><small class="text-muted">${formattedDate}</small>`;
            li.addEventListener('click', () => {
                document.querySelectorAll('.step-item').forEach(el => {
                    el.classList.remove('active');
                    if(el !== overviewLi) el.style.borderColor = 'var(--border-glass)';
                    if(el !== overviewLi) el.style.borderLeft = el.dataset.origBorder;
                });
                
                // Store original border left so we can restore it when deselected
                if (!li.dataset.origBorder) {
                    li.dataset.origBorder = li.style.borderLeft;
                }
                
                li.classList.add('active');
                li.style.borderColor = `rgb(${colorRgb})`;
                renderView(dayKey);
            });
            
            // Store original border left
            li.dataset.origBorder = `4px solid rgb(${colorRgb})`;
            
            stepsList.appendChild(li);
        });
    }

    // Initial render
    renderView('all');
});
