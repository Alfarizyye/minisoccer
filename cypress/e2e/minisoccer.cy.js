
describe('Smart & Simple Mini Soccer Booking System', () => {

    // ==========================================
    // DATA AKUN PENGUJIAN
    // ==========================================

    const email = 'alfa@gmail.com';
    const password = '123456';


    // ==========================================
    // FUNGSI LOGIN
    // ==========================================

    const loginAsUser = () => {

        cy.visit('/auth/login.php');

        cy.get('input[name="email"]').type(email);

        cy.get('input[name="password"]').type(password);

        cy.get('button[type="submit"]').click();

        cy.url().should('include', '/user/dashboard.php');

    };


    // ==========================================
    // TC-01: HALAMAN UTAMA
    // ==========================================

    it('TC-01 - Memastikan halaman utama dapat dibuka', () => {

        cy.visit('/');

        cy.get('body').should('be.visible');

        cy.url().should('include', 'booking-minisoccer');

    });


    // ==========================================
    // TC-02: LOGIN AKUN VALID
    // ==========================================

    it('TC-02 - Login menggunakan akun valid', () => {

        loginAsUser();

        cy.get('body').should('be.visible');

    });


    // ==========================================
    // TC-03: LOGIN PASSWORD SALAH
    // ==========================================

    it('TC-03 - Login menggunakan password salah', () => {

        cy.visit('/auth/login.php');

        cy.get('input[name="email"]')
            .type(email);

        cy.get('input[name="password"]')
            .type('password_salah_123');

        cy.get('button[type="submit"]').click();

        cy.contains(
            '.alert-danger',
            'Email atau password salah.'
        ).should('be.visible');

        cy.url().should('include', '/auth/login.php');

    });


    // ==========================================
    // TC-04: MEMBUKA HALAMAN BOOKING
    // ==========================================

    it('TC-04 - Memastikan halaman booking dapat dibuka', () => {

        loginAsUser();

        cy.visit('/user/booking.php');

        cy.contains('h2', 'Pesan Lapangan')
            .should('be.visible');

        cy.get('select[name="field_id"]')
            .should('be.visible');

        cy.get('input[name="booking_date"]')
            .should('be.visible');

        cy.get('select[name="start_time"]')
            .should('be.visible');

        cy.get('select[name="end_time"]')
            .should('be.visible');

        cy.contains('button', 'Konfirmasi Pesanan')
            .should('be.visible');

    });


    // ==========================================
    // TC-05: BOOKING DENGAN DATA VALID
    // ==========================================

    it('TC-05 - Melakukan pemesanan lapangan dengan data valid', function () {

        this.timeout(120000);

        loginAsUser();

        const maksimalPercobaan = 30;

        const toMinutes = (time) => {

            const [hour, minute] = time.split(':').map(Number);

            return hour * 60 + minute;

        };


        const cobaBooking = (percobaan = 0) => {

            if (percobaan >= maksimalPercobaan) {

                throw new Error(
                    'Tidak ditemukan jadwal kosong setelah 30 percobaan.'
                );

            }

            cy.visit('/user/booking.php');


            // ----------------------------------
            // MENGAMBIL DAFTAR LAPANGAN
            // ----------------------------------

            cy.get('select[name="field_id"] option')
                .then(($options) => {

                    const fields = $options.toArray()
                        .filter(option => option.value !== '');

                    expect(fields.length).to.be.greaterThan(0);

                    const fieldIndex = percobaan % fields.length;

                    const selectedField = fields[fieldIndex].value;

                    cy.get('select[name="field_id"]')
                        .select(selectedField);


                    // ----------------------------------
                    // MENGAMBIL JAM MULAI
                    // ----------------------------------

                    cy.get('select[name="start_time"] option')
                        .then(($startOptions) => {

                            const starts = $startOptions.toArray()
                                .filter(option => option.value !== '')
                                .map(option => option.value);


                            // ----------------------------------
                            // MENGAMBIL JAM SELESAI
                            // ----------------------------------

                            cy.get('select[name="end_time"] option')
                                .then(($endOptions) => {

                                    const ends = $endOptions.toArray()
                                        .filter(option => option.value !== '')
                                        .map(option => option.value);


                                    // ----------------------------------
                                    // MEMBUAT KOMBINASI JAM VALID
                                    // JAM MULAI MINIMAL 08:00
                                    // ----------------------------------

                                    const pairs = starts.flatMap(start =>

                                        ends
                                            .filter(end =>

                                                toMinutes(start) >= 480 &&
                                                toMinutes(end) > toMinutes(start)

                                            )
                                            .map(end => ({
                                                start,
                                                end
                                            }))

                                    );

                                    expect(pairs.length).to.be.greaterThan(0);


                                    // ----------------------------------
                                    // MEMILIH KOMBINASI JAM
                                    // ----------------------------------

                                    const pairIndex =
                                        Math.floor(percobaan / fields.length)
                                        % pairs.length;

                                    const selectedPair = pairs[pairIndex];


                                    // ----------------------------------
                                    // MENENTUKAN TANGGAL
                                    // ----------------------------------

                                    const bookingDate = new Date();

                                    bookingDate.setDate(
                                        bookingDate.getDate() + percobaan + 1
                                    );

                                    const year = bookingDate.getFullYear();

                                    const month = String(
                                        bookingDate.getMonth() + 1
                                    ).padStart(2, '0');

                                    const day = String(
                                        bookingDate.getDate()
                                    ).padStart(2, '0');

                                    const dateValue =
                                        `${year}-${month}-${day}`;


                                    // ----------------------------------
                                    // MENGISI FORM BOOKING
                                    // ----------------------------------

                                    cy.get('input[name="booking_date"]')
                                        .type(dateValue);

                                    cy.get('select[name="start_time"]')
                                        .select(selectedPair.start);

                                    cy.get('select[name="end_time"]')
                                        .select(selectedPair.end);


                                    cy.log(
                                        `Percobaan ${percobaan + 1}: ` +
                                        `Lapangan ${selectedField}, ` +
                                        `${dateValue}, ` +
                                        `${selectedPair.start}-` +
                                        `${selectedPair.end}`
                                    );


                                    // ----------------------------------
                                    // KONFIRMASI PEMESANAN
                                    // ----------------------------------

                                    cy.contains(
                                        'button',
                                        'Konfirmasi Pesanan'
                                    ).click();


                                    // ----------------------------------
                                    // MEMERIKSA HASIL
                                    // ----------------------------------

                                    cy.url().then((url) => {

                                        if (
                                            url.includes('/user/riwayat.php') &&
                                            url.includes('msg=booked')
                                        ) {

                                            cy.url().should(
                                                'include',
                                                '/user/riwayat.php'
                                            );

                                            cy.url().should(
                                                'include',
                                                'msg=booked'
                                            );

                                            cy.log(
                                                'Pemesanan berhasil!'
                                            );

                                        } else {

                                            cy.get('body').then(($body) => {

                                                const errorMessage = $body
                                                    .find('.bg-red-50, .alert-danger')
                                                    .text()
                                                    .trim();

                                                if (
                                                    errorMessage.includes(
                                                        'sudah dipesan'
                                                    )
                                                ) {

                                                    cy.log(
                                                        'Jadwal bentrok. ' +
                                                        'Mencoba jadwal lain.'
                                                    );

                                                    cobaBooking(
                                                        percobaan + 1
                                                    );

                                                } else {

                                                    throw new Error(
                                                        'Pemesanan gagal: ' +
                                                        (
                                                            errorMessage ||
                                                            'Penyebab tidak diketahui.'
                                                        )
                                                    );

                                                }

                                            });

                                        }

                                    });

                                });

                        });

                });

        };


        // MEMULAI PENGUJIAN BOOKING

        cobaBooking();

    });


    // ==========================================
    // TC-06: MELIHAT RIWAYAT PEMESANAN
    // ==========================================

    it('TC-06 - Melihat riwayat pemesanan', () => {

        loginAsUser();

        cy.visit('/user/riwayat.php');

        cy.url().should('include', '/user/riwayat.php');

        cy.get('body').should('be.visible');

        cy.contains('Riwayat').should('be.visible');

    });

});
