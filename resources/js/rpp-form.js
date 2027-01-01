const emptyMeeting = () => ({ isi_kegiatan: '', tanggal_kbm: '' });

export function rppForm(initial, key, hasErrors, maxMeetings = 4) {
    return {
        fields: initial,
        maxMeetings,
        saved: null,
        revision: '',
        status: 'Draf tersimpan otomatis di browser ini saat Anda mengetik.',
        busy: false,
        error: '',
        lastMaterial: '',

        init() {
            try {
                const draft = JSON.parse(localStorage.getItem(key));
                if (draft?.fields?.meetings?.length) {
                    this.revision = draft.revision;
                    if (!hasErrors) this.saved = draft;
                }
            } catch {
                this.status = 'Penyimpanan browser tidak tersedia. Simpan RPP sebelum keluar.';
            }
            this.$watch('fields', () => this.saveDraft());
            if (hasErrors) this.saveDraft();
        },

        resume() {
            this.fields = this.saved.fields;
            this.saved = null;
        },

        discard() {
            if (!confirm('Hapus draf di browser ini dan kembali ke isian awal?')) return;
            try {
                if (JSON.parse(localStorage.getItem(key))?.revision !== this.revision) {
                    location.reload();
                    return;
                }
                localStorage.removeItem(key);
                location.reload();
            } catch {
                this.status = 'Draf gagal dihapus dari browser.';
            }
        },

        saveDraft() {
            if (this.saved) return;
            try {
                const now = new Date();
                const stored = JSON.parse(localStorage.getItem(key));
                if ((stored?.revision ?? '') !== this.revision) {
                    this.status = 'Draf berubah di tab lain. Perubahan di tab ini belum tersimpan.';
                    return;
                }
                const revision = crypto.randomUUID();
                localStorage.setItem(key, JSON.stringify({
                    fields: this.fields, revision,
                    time: now.toLocaleString('id-ID'),
                }));
                this.revision = revision;
                this.status = 'Draf tersimpan di browser ini · ' + now.toLocaleTimeString('id-ID');
            } catch {
                this.status = 'Draf gagal disimpan. Simpan RPP sebelum keluar.';
            }
        },

        setWeek(option) {
            if (!this.fields.materi || this.fields.materi === this.lastMaterial) {
                this.fields.materi = option.dataset.material || '';
                this.lastMaterial = this.fields.materi;
            }
        },

        resizeMeetings(select) {
            const count = Number(select.value);
            const meetings = this.fields.meetings;
            if (!Number.isInteger(count) || count < 1 || count > maxMeetings) {
                select.value = meetings.length;
                return;
            }
            if (meetings.slice(count).some(m => m.isi_kegiatan || m.tanggal_kbm)
                && !confirm('Isian setelah pertemuan ke-' + count + ' akan dihapus. Kurangi jumlah pertemuan?')) {
                select.value = meetings.length;
                return;
            }
            meetings.splice(count);
            while (meetings.length < count) meetings.push(emptyMeeting());
            this.fields.meetingCountChosen = true;
        },

        addMeeting() {
            this.fields.meetingCountChosen = true;
            if (this.fields.meetings.length < maxMeetings) this.fields.meetings.push(emptyMeeting());
        },

        removeMeeting(index) {
            const meeting = this.fields.meetings[index];
            if ((meeting.isi_kegiatan || meeting.tanggal_kbm) && !confirm('Hapus pertemuan ini?')) return;
            this.fields.meetingCountChosen = true;
            this.fields.meetings.splice(index, 1);
        },

        async generate(form) {
            this.busy = true;
            this.error = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' },
                });
                const result = await response.json();
                if (!response.ok || !result.draft) {
                    this.error = result.errors?.foto_materi?.[0] || 'Draf belum berhasil dibuat. Periksa foto dan coba lagi.';
                    return;
                }
                this.applySuggestion(result.draft);
            } catch {
                this.error = 'Gagal memuat draf. Periksa koneksi dan coba lagi.';
            } finally {
                this.busy = false;
            }
        },

        applySuggestion(draft) {
            for (const name of ['materi','alokasi_waktu','tujuan_pembelajaran','pengetahuan','keterampilan','sikap']) {
                if (!this.fields[name] && draft[name]) this.fields[name] = draft[name];
            }
            if (!this.fields.meetings.some(m => m.isi_kegiatan || m.tanggal_kbm) && draft.meetings?.length) {
                const count = this.fields.meetingCountChosen || this.fields.meetings.length > 1
                    ? this.fields.meetings.length : Math.min(draft.meetings.length, maxMeetings);
                this.fields.meetings = Array.from({ length: count }, (_, i) => ({
                    ...emptyMeeting(), ...draft.meetings[i],
                }));
            }
        },
    };
}

const receipt = document.querySelector('[data-rpp-receipt]');
if (receipt?.dataset.rppKey?.startsWith('edu:rpp:')) {
    const { rppKey, rppReceipt } = receipt.dataset;
    try {
        if (JSON.parse(localStorage.getItem(rppKey))?.revision === rppReceipt) {
            localStorage.removeItem(rppKey);
        }
    } catch {
        // The server already saved the document even if browser storage is blocked.
    }
}
