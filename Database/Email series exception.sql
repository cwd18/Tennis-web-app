-- Apply before deploying the email changes. Existing flags remain unchanged.
ALTER TABLE FeatureFlags ADD COLUMN FeatureSeriesId INT DEFAULT NULL;

-- Retain Charles's sender for production series 1.
-- Other series use the tennis account.
INSERT INTO FeatureFlags (FeatureName, FeatureEnabled, FeatureDescription, FeatureSeriesId)
VALUES ('CharlesEmailSeriesException', TRUE,
        'Use Charles Gmail only for this series while testing the tennis sender', 1);

-- To end the exception:
-- UPDATE FeatureFlags SET FeatureEnabled = FALSE
-- WHERE FeatureName = 'CharlesEmailSeriesException';
