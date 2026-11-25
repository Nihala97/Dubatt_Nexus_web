{{-- Shared Workflow Timeline & Cancel Modal Partial --}}
{{-- Include in MES forms: @include('admin.mes.partials.workflow-timeline') --}}

<style>
    /* Workflow Timeline Panel (ERPNext style) */
    .workflow-timeline-card {
        background: var(--white, #fff);
        border: 1px solid var(--border, #e5e7eb);
        border-radius: 12px;
        margin-top: 24px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    }
    .workflow-timeline-head {
        padding: 14px 20px;
        background: #f9fafb;
        border-bottom: 1px solid var(--border, #e5e7eb);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .workflow-timeline-title {
        font-size: 13.5px;
        font-weight: 700;
        color: var(--text, #111827);
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .workflow-timeline-body {
        padding: 20px;
    }
    .wf-timeline {
        position: relative;
        padding-left: 28px;
    }
    .wf-timeline::before {
        content: '';
        position: absolute;
        top: 6px;
        bottom: 6px;
        left: 9px;
        width: 2px;
        background: #e5e7eb;
    }
    .wf-timeline-item {
        position: relative;
        margin-bottom: 18px;
    }
    .wf-timeline-item:last-child {
        margin-bottom: 0;
    }
    .wf-timeline-dot {
        position: absolute;
        left: -28px;
        top: 3px;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #fff;
        border: 2px solid #9ca3af;
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 2;
    }
    .wf-timeline-dot.created {
        border-color: #3b82f6;
        color: #3b82f6;
    }
    .wf-timeline-dot.submitted {
        border-color: #10b981;
        color: #10b981;
    }
    .wf-timeline-dot.cancelled {
        border-color: #ef4444;
        color: #ef4444;
    }
    .wf-timeline-dot svg {
        width: 11px;
        height: 11px;
        stroke: currentColor;
        stroke-width: 2.5;
        fill: none;
    }
    .wf-timeline-content {
        background: #f9fafb;
        border: 1px solid #f3f4f6;
        border-radius: 8px;
        padding: 9px 13px;
        font-size: 13px;
    }
    .wf-timeline-meta {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 3px;
    }
    .wf-timeline-user {
        font-weight: 700;
        color: var(--text, #111827);
    }
    .wf-timeline-action {
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .wf-timeline-action.created {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .wf-timeline-action.submitted {
        background: #ecfdf5;
        color: #047857;
    }
    .wf-timeline-action.cancelled {
        background: #fef2f2;
        color: #b91c1c;
    }
    .wf-timeline-time {
        font-size: 11.5px;
        color: var(--text-muted, #6b7280);
        margin-left: auto;
        cursor: help;
    }
    .wf-timeline-remarks {
        color: #374151;
        margin-top: 4px;
        font-size: 12.5px;
        word-break: break-word;
    }

    /* Cancel Reason Modal */
    .wf-modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.45);
        backdrop-filter: blur(2px);
        z-index: 1050;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .wf-modal-overlay.open {
        display: flex;
    }
    .wf-modal-box {
        background: #fff;
        border-radius: 12px;
        width: 100%;
        max-width: 480px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        overflow: hidden;
        animation: wfModalFade .2s ease-out;
    }
    @keyframes wfModalFade {
        from { opacity: 0; transform: scale(0.96); }
        to { opacity: 1; transform: scale(1); }
    }
    .wf-modal-head {
        padding: 16px 20px;
        background: #fff;
        border-bottom: 1px solid var(--border, #e5e7eb);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .wf-modal-title {
        font-size: 15px;
        font-weight: 700;
        color: #b91c1c;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .wf-modal-close {
        background: none;
        border: none;
        font-size: 18px;
        color: #9ca3af;
        cursor: pointer;
        padding: 4px;
        line-height: 1;
    }
    .wf-modal-close:hover {
        color: #374151;
    }
    .wf-modal-body {
        padding: 20px;
    }
    .wf-modal-footer {
        padding: 12px 20px;
        background: #f9fafb;
        border-top: 1px solid var(--border, #e5e7eb);
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }
    .wf-alert {
        display: none;
        padding: 10px 14px;
        border-radius: 7px;
        font-size: 12.5px;
        margin-bottom: 14px;
    }
    .wf-alert.error {
        display: block;
        background: #fee2e2;
        border: 1px solid #fca5a5;
        color: #991b1b;
    }
    .btn-cancel-doc {
        background: #fee2e2;
        color: #dc2626;
        border: 1.5px solid #fca5a5;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-cancel-doc:hover {
        background: #fca5a5;
    }
</style>

{{-- CANCEL REASON MODAL --}}
<div class="wf-modal-overlay" id="wfCancelModal" onclick="if(event.target===this)WorkflowEngine.closeCancelModal()">
    <div class="wf-modal-box">
        <div class="wf-modal-head">
            <span class="wf-modal-title">
                <svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="15" y1="9" x2="9" y2="15"/>
                    <line x1="9" y1="9" x2="15" y2="15"/>
                </svg>
                Cancel Document
            </span>
            <button type="button" class="wf-modal-close" onclick="WorkflowEngine.closeCancelModal()">✕</button>
        </div>
        <div class="wf-modal-body">
            <div id="wfCancelAlert" class="wf-alert"></div>
            <p style="font-size:13px;color:var(--text-muted,#4b5563);margin-bottom:12px">
                Cancelling will revert this document to <strong>Draft</strong> and reverse any posted inventory entries. Please state the reason:
            </p>
            <div style="margin-bottom:6px">
                <label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px;color:var(--text,#374151)">
                    Reason for Cancellation <span style="color:#dc2626">*</span>
                </label>
                <textarea id="wfCancelReason" rows="3" style="width:100%;border:1.5px solid var(--border,#d1d5db);border-radius:8px;padding:9px 12px;font-size:13px;font-family:inherit;outline:none;" placeholder="Enter reason (at least 5 characters)..."></textarea>
                <div id="wfCancelReasonErr" style="font-size:12px;color:#dc2626;margin-top:4px;display:none;">Reason must be at least 5 characters.</div>
            </div>
        </div>
        <div class="wf-modal-footer">
            <button type="button" class="btn btn-outline btn-sm" onclick="WorkflowEngine.closeCancelModal()">Dismiss</button>
            <button type="button" class="btn btn-danger btn-sm" id="btnWfConfirmCancel" onclick="WorkflowEngine.submitCancel()">
                Confirm Cancellation
            </button>
        </div>
    </div>
</div>

{{-- TIMELINE PANEL --}}
<div class="workflow-timeline-card" id="wfTimelineCard" style="display:none;">
    <div class="workflow-timeline-head">
        <div class="workflow-timeline-title">
            <svg viewBox="0 0 24 24" style="width:16px;height:16px;stroke:var(--green,#16a34a);fill:none;stroke-width:2">
                <circle cx="12" cy="12" r="10"/>
                <polyline points="12 6 12 12 16 14"/>
            </svg>
            <span>Document Timeline</span>
        </div>
        <button type="button" class="btn btn-outline btn-xs" onclick="WorkflowEngine.refreshTimeline()" style="font-size:11px;padding:3px 8px;">
            Refresh
        </button>
    </div>
    <div class="workflow-timeline-body">
        <div class="wf-timeline" id="wfTimelineContainer">
            <div style="font-size:12px;color:var(--text-muted,#6b7280);">Loading timeline...</div>
        </div>
    </div>
</div>

<script>
    window.WorkflowEngine = {
        config: {
            moduleSlug: '',
            apiPrefix: '',
            docId: null,
            onCancelled: null,
        },

        init(options) {
            this.config = Object.assign(this.config, options);
            if (this.config.docId) {
                document.getElementById('wfTimelineCard').style.display = 'block';
                this.refreshTimeline();
            }
        },

        openCancelModal() {
            const modal = document.getElementById('wfCancelModal');
            const alertBox = document.getElementById('wfCancelAlert');
            const reasonInput = document.getElementById('wfCancelReason');
            const errBox = document.getElementById('wfCancelReasonErr');

            alertBox.className = 'wf-alert';
            alertBox.textContent = '';
            reasonInput.value = '';
            errBox.style.display = 'none';
            modal.classList.add('open');
            setTimeout(() => reasonInput.focus(), 100);
        },

        closeCancelModal() {
            document.getElementById('wfCancelModal').classList.remove('open');
        },

        async submitCancel() {
            const reason = document.getElementById('wfCancelReason').value.trim();
            const errBox = document.getElementById('wfCancelReasonErr');
            const alertBox = document.getElementById('wfCancelAlert');
            const btn = document.getElementById('btnWfConfirmCancel');

            if (!this.config.docId || this.config.docId === 'null') {
                alertBox.className = 'wf-alert error';
                alertBox.textContent = 'Invalid or missing document ID. Please reload the page.';
                return;
            }

            if (!reason || reason.length < 5) {
                errBox.style.display = 'block';
                return;
            }
            errBox.style.display = 'none';
            alertBox.className = 'wf-alert';

            btn.disabled = true;
            btn.textContent = 'Cancelling...';

            try {
                const url = `${this.config.apiPrefix}/${this.config.docId}/cancel`;
                const res = await apiFetch(url, {
                    method: 'POST',
                    body: JSON.stringify({ reason: reason })
                });

                const data = await res.json();
                btn.disabled = false;
                btn.textContent = 'Confirm Cancellation';

                if (res.ok && data.status === 'ok') {
                    this.closeCancelModal();
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Document cancelled successfully.');
                    } else if (typeof showAlert === 'function') {
                        showAlert(data.message || 'Document cancelled successfully.', 'success');
                    }

                    await this.refreshTimeline();

                    if (typeof this.config.onCancelled === 'function') {
                        this.config.onCancelled(data);
                    }
                } else {
                    alertBox.className = 'wf-alert error';
                    alertBox.textContent = data.message || 'Failed to cancel document.';
                }
            } catch (err) {
                btn.disabled = false;
                btn.textContent = 'Confirm Cancellation';
                alertBox.className = 'wf-alert error';
                alertBox.textContent = 'A network error occurred while cancelling.';
            }
        },

        async refreshTimeline() {
            if (!this.config.docId) return;
            const container = document.getElementById('wfTimelineContainer');
            try {
                const url = `${this.config.apiPrefix}/${this.config.docId}/workflow`;
                const res = await apiFetch(url);
                if (!res || !res.ok) {
                    container.innerHTML = '<div style="font-size:12px;color:var(--text-muted);">No timeline events recorded yet.</div>';
                    return;
                }
                const json = await res.json();
                const logs = json.data || [];
                if (!logs.length) {
                    container.innerHTML = '<div style="font-size:12px;color:var(--text-muted);">No timeline events recorded yet.</div>';
                    return;
                }

                container.innerHTML = logs.map(log => {
                    const action = (log.action || '').toLowerCase();
                    const iconSvg = action === 'cancelled'
                        ? '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>'
                        : (action === 'submitted'
                            ? '<polyline points="20 6 9 17 4 12"/>'
                            : '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>');

                    const remarksHtml = log.remarks
                        ? `<div class="wf-timeline-remarks">${this.escapeHtml(log.remarks)}</div>`
                        : '';

                    return `
                        <div class="wf-timeline-item">
                            <div class="wf-timeline-dot ${action}">
                                <svg viewBox="0 0 24 24">${iconSvg}</svg>
                            </div>
                            <div class="wf-timeline-content">
                                <div class="wf-timeline-meta">
                                    <span class="wf-timeline-user">${this.escapeHtml(log.user_name || 'User')}</span>
                                    <span class="wf-timeline-action ${action}">${this.escapeHtml(action)}</span>
                                    <span class="wf-timeline-time" title="${this.escapeHtml(log.created_at_formatted || log.created_at || '')}">
                                        ${this.escapeHtml(log.created_at_human || log.created_at || '')}
                                    </span>
                                </div>
                                ${remarksHtml}
                            </div>
                        </div>
                    `;
                }).join('');
            } catch (err) {
                container.innerHTML = '<div style="font-size:12px;color:var(--text-muted);">Failed to load timeline.</div>';
            }
        },

        escapeHtml(str) {
            if (str == null) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }
    };
</script>

