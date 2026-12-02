UPDATE units
SET image_url = CONCAT('img/units/', LOWER(category), IF(id % 2 = 0, '2', '1'), '.jpg');