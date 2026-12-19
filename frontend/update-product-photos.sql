-- Tos Decor: use the real product photos from "Source Pic" (run once in phpMyAdmin on the tos_decor database)
SET NAMES utf8mb4;
UPDATE products SET images = '["/img/products/real/paper-lantern-1.jpg", "/img/products/real/paper-lantern-2.jpg", "/img/products/real/paper-lantern-3.jpg"]' WHERE name = 'Paper lantern';
UPDATE products SET images = '["/img/products/real/led-lights-warm.jpg", "/img/products/real/led-lights-multi.jpg"]' WHERE name = 'LED string lights';
UPDATE products SET images = '["/img/products/real/star-lantern-1.jpg", "/img/products/real/star-lantern-2.jpg"]' WHERE name = 'Star lantern';
UPDATE products SET images = '["/img/products/real/flag-garland-five.jpg", "/img/products/real/flag-garland-cambodia.jpg"]' WHERE name = 'Five-colour flag garland';
UPDATE products SET images = '["/img/products/real/bunting-1.jpg", "/img/products/real/bunting-2.jpg"]' WHERE name = 'Triangle bunting';
UPDATE products SET images = '["/img/products/real/lotus-lamp.jpg"]' WHERE name = 'Lotus decoration';
UPDATE products SET images = '["/img/products/real/banner-1.jpg", "/img/products/real/banner-2.jpg", "/img/products/real/banner-3.jpg", "/img/products/real/banner-4.jpg", "/img/products/real/banner-5.jpg"]' WHERE name = '"Happy New Year" banner';
UPDATE products SET images = '["/img/products/real/krama.jpg"]' WHERE name = 'Krama gift scarf';
UPDATE products SET images = '["/img/products/real/rattan-star.jpg"]' WHERE name = 'Rattan star hanging';
