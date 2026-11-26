<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
    <xsl:output method="html" encoding="UTF-8" omit-xml-declaration="yes"/>

    <xsl:param name="discipline" select="''"/>
    <xsl:param name="day" select="''"/>
    <xsl:param name="format" select="''"/>

    <xsl:template match="/schedule">
        <xsl:variable name="filtered" select="tournament[
            ($discipline = '' or discipline = $discipline) and
            ($day = '' or day = $day) and
            ($format = '' or format = $format)
        ]"/>

        <xsl:choose>
            <xsl:when test="count($filtered) = 0">
                <div class="booking-item-card text-center py-4 text-secondary">
                    По выбранным фильтрам турниров не найдено.
                </div>
            </xsl:when>
            <xsl:otherwise>
                <div class="d-flex flex-column gap-3">
                    <xsl:for-each select="$filtered">
                        <div class="schedule-card d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 px-4 py-3">
                            
                            <!-- Дата и время -->
                            <div class="schedule-col-date">
                                <div class="fw-bold">
                                    <xsl:value-of select="date"/> | <xsl:value-of select="time"/>
                                </div>
                                <div class="booking-sublabel">
                                    <xsl:value-of select="day"/>
                                </div>
                            </div>

                            <!-- Дисциплина и название -->
                            <div class="schedule-col-title flex-grow-1">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="discipline-badge">
                                        <xsl:value-of select="discipline"/>
                                    </span>
                                    <span class="fw-bold fs-6">
                                        <xsl:value-of select="title"/>
                                    </span>
                                </div>
                                <div class="booking-sublabel mt-1">
                                    ФОРМАТ: <xsl:value-of select="format"/>
                                </div>
                            </div>

                            <!-- Взнос / Призовой -->
                            <div class="schedule-col-prize">
                                <div class="fw-semibold">
                                    <xsl:value-of select="entry_fee"/> / <span style="color: #fff;"><xsl:value-of select="prize"/></span>
                                </div>
                                <div class="booking-sublabel">ВЗНОС / ПРИЗОВОЙ</div>
                            </div>

                            <!-- Статус -->
                            <div class="schedule-col-status">
                                <div class="fw-semibold">
                                    <xsl:choose>
                                        <xsl:when test="status = 'Открыта'">
                                            <span style="color: #4ade80;"><xsl:value-of select="status"/></span>
                                        </xsl:when>
                                        <xsl:otherwise>
                                            <span style="color: var(--text-muted);"><xsl:value-of select="status"/></span>
                                        </xsl:otherwise>
                                    </xsl:choose>
                                </div>
                                <div class="booking-sublabel">СТАТУС</div>
                            </div>

                            <!-- Действие -->
                            <div class="schedule-col-action text-lg-end">
                                <xsl:choose>
                                    <xsl:when test="status = 'Открыта'">
                                        <button type="button"
                                                class="btn btn-cyber-outline btn-sm px-4 w-100 js-register-tournament"
                                                data-title="{title}"
                                                data-discipline="{discipline}"
                                                data-date="{date} {time}">
                                            Участвовать
                                        </button>
                                    </xsl:when>
                                    <xsl:otherwise>
                                        <button type="button" class="btn btn-cyber-outline btn-sm px-4 w-100" disabled="disabled">
                                            Скоро
                                        </button>
                                    </xsl:otherwise>
                                </xsl:choose>
                            </div>

                        </div>
                    </xsl:for-each>
                </div>
            </xsl:otherwise>
        </xsl:choose>
    </xsl:template>
</xsl:stylesheet>