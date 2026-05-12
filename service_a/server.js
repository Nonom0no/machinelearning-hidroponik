const express = require('express');
const rateLimit = require('express-rate-limit');
const fetch = require('node-fetch');

const app = express();
app.use(express.json());

const PORT = process.env.PORT || 4090;
const SERVICE_B_URL = process.env.SERVICE_B_URL || 'http://localhost:4190';

// Rate Limiting maks 5 request per menit per IP
const limiter = rateLimit({
    windowMs: 60 * 1000,
    max: 5,
    standardHeaders: true,
    legacyHeaders: false,
    message: {
        status: 429,
        error: 'Terlalu banyak permintaan, coba lagi nanti.',
        retry_after: '60 detik'
    }
});

app.use(limiter);

// GET /
app.get('/', (req, res) => {
    res.json({
        status: 'Service A aktif',
        service: 'API Gateway (Node.js + Express)',
        port: PORT,
        service_b: SERVICE_B_URL
    });
});

// POST /klasifikasi
app.post('/klasifikasi', async (req, res) => {
    const { ph, lembap_udara } = req.body;

    if (ph === undefined || lembap_udara === undefined) {
        return res.status(400).json({ error: "Field 'ph' dan 'lembap_udara' wajib diisi." });
    }

    if (typeof ph !== 'number' || typeof lembap_udara !== 'number') {
        return res.status(400).json({ error: "Nilai 'ph' dan 'lembap_udara' harus berupa angka." });
    }

    try {
        const response = await fetch(`${SERVICE_B_URL}/prediksi`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ph, lembap_udara })
        });

        const data = await response.json();

        if (!response.ok) {
            return res.status(502).json({ error: 'Service B mengembalikan error.', detail: data });
        }

        return res.status(200).json({
            input: { ph, lembap_udara },
            prediksi: data.prediksi,
            model_confidence: data.nilai_confidence
        });

    } catch (err) {
        return res.status(503).json({
            error: 'Tidak dapat menghubungi Service B.',
            detail: err.message
        });
    }
});

// GET /riwayat 
app.get('/riwayat', async (req, res) => {
    try {
        const response = await fetch(`${SERVICE_B_URL}/riwayat`);
        const data = await response.json();
        return res.status(200).json(data);
    } catch (err) {
        return res.status(503).json({
            error: 'Tidak dapat menghubungi Service B.',
            detail: err.message
        });
    }
});

// GET /riwayat/:id
app.get('/riwayat/:id', async (req, res) => {
    const { id } = req.params;
    try {
        const response = await fetch(`${SERVICE_B_URL}/riwayat/${id}`);
        const data = await response.json();
        return res.status(response.status).json(data);
    } catch (err) {
        return res.status(503).json({
            error: 'Tidak dapat menghubungi Service B.',
            detail: err.message
        });
    }
});

// DELETE /riwayat/:id
app.delete('/riwayat/:id', async (req, res) => {
    const { id } = req.params;
    try {
        const response = await fetch(`${SERVICE_B_URL}/riwayat/${id}`, {
            method: 'DELETE'
        });
        const data = await response.json();
        return res.status(response.status).json(data);
    } catch (err) {
        return res.status(503).json({
            error: 'Tidak dapat menghubungi Service B.',
            detail: err.message
        });
    }
});

app.listen(PORT, () => {
    console.log(`[Service A] Berjalan di http://localhost:${PORT}`);
    console.log(`[Service A] Service B URL : ${SERVICE_B_URL}`);
});