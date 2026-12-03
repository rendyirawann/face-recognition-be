// Migrasi disematkan ke biner oleh `sqlx::migrate!("./migrations")`.
// Tanpa baris ini, commit yang HANYA menambah berkas .sql tidak memicu
// kompilasi ulang, sehingga `cargo build` menghasilkan biner lama tanpa
// migrasi baru — diam-diam, di server juga. Saran resmi sqlx.
fn main() {
    println!("cargo:rerun-if-changed=migrations");
}
