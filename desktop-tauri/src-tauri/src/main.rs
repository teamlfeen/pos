// بلا نافذة طرفية في ويندوز (الإصدار)
#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]

fn main() {
    lfeen_pos_lib::run()
}
